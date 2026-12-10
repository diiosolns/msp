<?php

namespace App\Services\Clients;

use App\Models\Clients\ClientContact;
use App\Models\Clients\ClientAddresse;
use App\Models\Clients\ClientEmployment;
use App\Models\Clients\ClientProfile;
use App\Services\Audit\AuditService;
use App\Services\Support\BaseService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

class ClientService extends BaseService
{
    public function __construct(TenantContext $tenantContext, private readonly AuditService $audit)
    {
        parent::__construct($tenantContext);
    }

    public function create(array $data, array $contacts = [], array $extra = []): ClientProfile
    {
        $tenant = $this->tenantId();
        if (isset($data['tenant_id']) && (int)$data['tenant_id'] !== $tenant) throw new \LogicException('Tenant mismatch.');
        $data['tenant_id'] = $tenant;
        $data = $this->validateProfile($data, $tenant);
        $this->validateContacts($contacts);
        return $this->transaction(function () use ($data, $contacts, $tenant, $extra) {
            $record = new ClientProfile();
            $record->fill($data);
            $record->forceFill(['client_type' => $data['client_type']]);
            $record->save();
            $this->saveContacts($record, $contacts, false);
            $this->saveSupplementary($record, $extra);
            $this->audit->record('clientprofile.created', $record, [], $record->getAttributes());
            return $record->fresh(['clientContacts']);
        });
    }

    public function update(ClientProfile $record, array $data, ?array $contacts = null, array $extra = []): ClientProfile
    {
        if ((int)$record->tenant_id !== $this->tenantId()) abort(404);
        unset($data['tenant_id'], $data['registered_by'], $data['kyc_status'], $data['status'], $data['kyc_decided_by'], $data['kyc_decided_at']);
        $data = $this->validateProfile($data, $this->tenantId(), (int) $record->id, false);
        if ($contacts !== null) $this->validateContacts($contacts);
        return $this->transaction(function () use ($record, $data, $contacts, $extra) {
            $locked = ClientProfile::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $before = $locked->getOriginal();
            if ($locked->kyc_status === 'submitted') {
                throw ValidationException::withMessages(['client' => 'KYC is submitted. Request changes through the reviewer before editing.']);
            }
            $locked->fill($data);
            $profileChanged = $locked->isDirty();
            $locked->save();
            $contactsChanged = $contacts !== null && $this->contactsChanged($locked, $contacts);
            if ($contacts !== null) $this->saveContacts($locked, $contacts, true);
            $extraChanged = $this->supplementaryChanged($locked, $extra);
            $this->saveSupplementary($locked, $extra);
            // Profile changes invalidate prior KYC approval. Preserve financial account status.
            if (($profileChanged || $contactsChanged || $extraChanged) && in_array($locked->kyc_status, ['approved','verified'], true)) {
                $old = $locked->kyc_status;
                $locked->update(['kyc_status'=>'pending', 'kyc_assigned_to'=>null, 'kyc_decided_by'=>null, 'kyc_decided_at'=>null]);
                if (\Illuminate\Support\Facades\Schema::hasTable('client_kyc_events')) DB::table('client_kyc_events')->insert([
                    'tenant_id'=>$locked->tenant_id,'client_id'=>$locked->id,'actor_id'=>auth()->id(),
                    'action'=>'profile_changed','from_status'=>$old,'to_status'=>'pending',
                    'kyc_version'=>$locked->kyc_version ?? 0,'notes'=>'Profile or next-of-kin updated; KYC must be reassessed.',
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $this->audit->record('clientprofile.updated', $locked, $before, $locked->getAttributes());
            return $locked->fresh(['clientContacts']);
        });
    }

    /** Ensure required columns are provided without weakening the database constraints. */
    private function validateProfile(array $data, int $tenant, ?int $exceptId = null, bool $creating = true): array
    {
        if ($creating && !filled($data['client_type'] ?? null)) {
            // Backwards compatibility for the existing individual registration form.
            // Business registrations must explicitly submit client_type=business.
            $data['client_type'] = filled($data['business_name'] ?? null) ? 'business' : 'individual';
        }
        if (isset($data['client_type'])) {
            $data['client_type'] = strtolower(trim((string) $data['client_type']));
        }
        $rules = [
            'client_type' => [$creating ? 'required' : 'sometimes', 'in:individual,business'],
            'branch_id' => [$creating ? 'required' : 'sometimes', 'integer',
                \Illuminate\Validation\Rule::exists('branch_offices', 'id')->where('tenant_id', $tenant)],
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
        ];
        Validator::make($data, $rules)->validate();
        $type = $data['client_type'] ?? null;
        if ($creating && $type === 'individual' && (!filled($data['first_name'] ?? null) || !filled($data['last_name'] ?? null))) {
            throw ValidationException::withMessages(['first_name' => 'First and last name are required for individual clients.']);
        }
        if ($creating && $type === 'business' && !filled($data['business_name'] ?? null)) {
            throw ValidationException::withMessages(['business_name' => 'Business name is required for business clients.']);
        }
        // Avoid silently inserting an exact duplicate within the same tenant.
        // Shared household phone numbers are allowed; identity is not inferred from phone alone.
        if ($creating && filled($data['email'] ?? null) && filled($data['phone'] ?? null)) {
            $exists = ClientProfile::query()->where('tenant_id', $tenant)
                ->where('email', $data['email'])->where('phone', $data['phone'])->exists();
            if ($exists) throw ValidationException::withMessages(['email' => 'A client with this email and phone already exists in this institution.']);
        }
        return $data;
    }

    private function validateContacts(array $contacts): void
    {
        Validator::make(['contacts' => $contacts], [
            'contacts' => ['array'],
            'contacts.*.id' => ['nullable', 'integer', 'min:1'],
            'contacts.*.full_name' => ['required', 'string', 'max:255'],
            'contacts.*.relationship' => ['required', 'string', 'max:255'],
            'contacts.*.phone' => ['required', 'string', 'max:255'],
            'contacts.*.email' => ['nullable', 'email', 'max:255'],
        ])->validate();
    }

    private function contactsChanged(ClientProfile $record, array $contacts): bool
    {
        $existing = ClientContact::query()->where('tenant_id', $this->tenantId())
            ->where('client_id', $record->id)->where('is_emergency', true)->get();
        if ($existing->count() !== count($contacts)) return true;
        foreach ($contacts as $item) {
            $old = $existing->firstWhere('id', (int) ($item['id'] ?? 0));
            if (!$old) return true;
            foreach (['full_name', 'relationship', 'phone', 'email', 'address'] as $field) {
                if (trim((string) ($old->{$field} ?? '')) !== trim((string) ($item[$field] ?? ''))) return true;
            }
        }
        return false;
    }

    private function supplementaryChanged(ClientProfile $record, array $extra): bool
    {
        if (!$extra) return false;
        $address = ClientAddresse::query()->where('tenant_id', $this->tenantId())
            ->where('client_id', $record->id)->where('address_type', 'residential')->where('is_primary', true)->first();
        foreach (['region', 'district', 'ward', 'street', 'address' => 'address_line', 'country_code'] as $input => $field) {
            if (is_int($input)) $input = $field;
            if (array_key_exists($input, $extra) && trim((string) ($extra[$input] ?? '')) !== trim((string) ($address->{$field} ?? ''))) return true;
        }
        $employment = ClientEmployment::query()->where('tenant_id', $this->tenantId())->where('client_id', $record->id)->first();
        foreach (['employer_name', 'employment_type'] as $field) {
            if (array_key_exists($field, $extra) && trim((string) ($extra[$field] ?? '')) !== trim((string) ($employment->{$field} ?? ''))) return true;
        }
        return false;
    }

    /** Primary residential address and optional employment are part of the same onboarding transaction. */
    private function saveSupplementary(ClientProfile $record, array $extra): void
    {
        $tenant = $this->tenantId();
        $hasAddress = collect(['region','district','ward','street','address'])->contains(fn($key) => filled($extra[$key] ?? null));
        if ($hasAddress) {
            $payload = [
                'country_code'=>strtoupper($extra['country_code'] ?? 'TZ'),
                'region'=>$extra['region'] ?? null,'district'=>$extra['district'] ?? null,
                'ward'=>$extra['ward'] ?? null,'street'=>$extra['street'] ?? null,
                'address_line'=>$extra['address'] ?? null,'is_primary'=>true,
            ];
            $existing=ClientAddresse::query()->where('tenant_id',$tenant)->where('client_id',$record->id)
                ->where('address_type','residential')->where('is_primary',true)->first();
            if ($existing) $existing->update($payload);
            else ClientAddresse::query()->create($payload + ['tenant_id'=>$tenant,'client_id'=>$record->id,'address_type'=>'residential']);
        }
        if (filled($extra['employer_name'] ?? null)) {
            $payload=['employer_name'=>$extra['employer_name'],
                'employment_type'=>$extra['employment_type'] ?? 'employed',
                'monthly_income'=>$record->monthly_income];
            $existing=ClientEmployment::query()->where('tenant_id',$tenant)->where('client_id',$record->id)->first();
            if ($existing) $existing->update($payload);
            else ClientEmployment::query()->create($payload+['tenant_id'=>$tenant,'client_id'=>$record->id]);
        }
    }

    public function saveContacts(ClientProfile $record, array $contacts, bool $replace): void
    {
        $tenant = $this->tenantId();
        $kept = [];
        foreach ($contacts as $item) {
            $payload = [
                'full_name'=>trim($item['full_name']), 'relationship'=>$item['relationship'],
                'phone'=>trim($item['phone']), 'email'=>$item['email'] ?? null,
                'address'=>$item['address'] ?? null, 'is_emergency'=>true,
            ];
            if (!empty($item['id'])) {
                $contact = ClientContact::query()->where('tenant_id',$tenant)->where('client_id',$record->id)
                    ->where('is_emergency',true)->findOrFail((int)$item['id']);
                $contact->update($payload);
            } else {
                $contact = ClientContact::query()->create($payload + ['tenant_id'=>$tenant,'client_id'=>$record->id]);
            }
            $kept[] = $contact->id;
        }
        if ($replace) {
            $query = ClientContact::query()->where('tenant_id',$tenant)->where('client_id',$record->id)->where('is_emergency',true);
            if ($kept) $query->whereNotIn('id',$kept);
            $query->delete();
        }
    }

    public function delete(ClientProfile $record): void
    {
        $this->transaction(function () use ($record) {
            $this->audit->record('clientprofile.deleted',$record,$record->getAttributes(),[]);
            $record->delete();
        });
    }
}
