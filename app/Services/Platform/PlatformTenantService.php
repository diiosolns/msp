<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlatformTenantService
{
    public const STATUSES = ['pending','active','suspended','rejected','inactive'];

    public function find(int $id): object
    {
        return DB::table('tenant_institutions')->where('id', $id)->first() ?? abort(404);
    }

    public function list(array $filters)
    {
        return DB::table('tenant_institutions')
            ->when($filters['search'] ?? null, function ($q, $term) {
                $q->where(function ($q) use ($term) {
                    $q->where('legal_name', 'like', '%'.$term.'%')->orWhere('trading_name', 'like', '%'.$term.'%')
                      ->orWhere('code', 'like', '%'.$term.'%')->orWhere('slug', 'like', '%'.$term.'%')
                      ->orWhere('email', 'like', '%'.$term.'%');
                });
            })
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function statistics(): array
    {
        $result = DB::table('tenant_institutions')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        return ['all' => (int) $result->sum()] + collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($result[$s] ?? 0)])->all();
    }

    /**
     * Registers the institution with its default roles and (Phase 9E) its owner account when owner_email is given.
     *
     * @return array{id:int,owner_id:?int,owner_email:?string,owner_created:bool}
     */
    public function create(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $this->checkUnique($data);
            $id = DB::table('tenant_institutions')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'code' => strtoupper($data['code']),
                'slug' => Str::slug($data['slug']),
                'legal_name' => $data['legal_name'], 'trading_name' => $data['trading_name'] ?? null,
                'registration_number' => $data['registration_number'] ?? null,
                'tax_number' => $data['tax_number'] ?? null, 'license_number' => $data['license_number'] ?? null,
                'license_expiry' => $data['license_expiry'] ?? null, 'institution_type' => $data['institution_type'],
                'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'address' => $data['address'] ?? null,
                'country_code' => strtoupper($data['country_code']), 'currency_code' => strtoupper($data['currency_code']),
                'timezone' => $data['timezone'], 'status' => 'pending', 'metadata' => json_encode([]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // Every new institution gets the catalogue and default roles (idempotent, no user assignments).
            app(\App\Services\Access\TenantRoleProvisioner::class)->provision((int) $id);
            $ownerId = null; $created = false;
            if (!empty($data['owner_email'])) {
                [$ownerId, $created] = app(\App\Services\Tenancy\InstitutionOwnerProvisioner::class)
                    ->createOrAttach((int) $id, (string) $data['owner_name'], (string) $data['owner_email'], $data['owner_phone'] ?? null);
            }
            Log::notice('platform.tenant.created', ['tenant_id'=>$id, 'owner_user_id'=>$ownerId, 'owner_created'=>$created, 'actor_id'=>auth()->id()]);
            return ['id'=>(int) $id, 'owner_id'=>$ownerId, 'owner_email'=>$ownerId ? strtolower(trim((string) $data['owner_email'])) : null, 'owner_created'=>$created];
        });
    }

    public function update(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            $this->find($id);
            $this->checkUnique($data, $id);
            $values = collect($data)->only([
                'code','slug','legal_name','trading_name','registration_number','tax_number','license_number',
                'license_expiry','institution_type','email','phone','address','country_code','currency_code','timezone'
            ])->all();
            foreach (['code','country_code','currency_code'] as $key) if (isset($values[$key])) $values[$key] = strtoupper($values[$key]);
            if (isset($values['slug'])) $values['slug'] = Str::slug($values['slug']);
            $values['updated_at'] = now();
            DB::table('tenant_institutions')->where('id', $id)->update($values);
            Log::notice('platform.tenant.updated', ['tenant_id'=>$id, 'actor_id'=>auth()->id()]);
        });
    }

    private function checkUnique(array $data, ?int $exclude = null): void
    {
        foreach (['code','slug'] as $field) {
            $value = $field === 'code' ? strtoupper($data[$field]) : Str::slug($data[$field]);
            $exists = DB::table('tenant_institutions')->where($field, $value)
                ->when($exclude, fn ($q) => $q->where('id','!=',$exclude))->exists();
            if ($exists) throw ValidationException::withMessages([$field => 'This '.$field.' is already registered.']);
        }
    }

    public function changeStatus(int $id, string $status, ?string $reason = null): void
    {
        if (!in_array($status, self::STATUSES, true)) abort(422);
        DB::transaction(function () use ($id, $status, $reason) {
            $tenant = DB::table('tenant_institutions')->where('id', $id)->lockForUpdate()->first();
            if (!$tenant) abort(404);
            $allowed = [
                'pending' => ['active','rejected','inactive'],
                'active' => ['suspended','inactive'],
                'suspended' => ['active','inactive'],
                'rejected' => ['pending','inactive'],
                'inactive' => ['pending','active'],
            ];
            if ($tenant->status === $status) return;
            if (!in_array($status, $allowed[$tenant->status] ?? [], true)) {
                throw ValidationException::withMessages(['status'=>'This status transition is not permitted.']);
            }
            if ($status === 'active' && $tenant->license_expiry && $tenant->license_expiry < now()->toDateString()) {
                throw ValidationException::withMessages(['status'=>'Cannot activate an institution with an expired licence.']);
            }
            $meta = json_decode($tenant->metadata ?: '{}', true);
            if (!is_array($meta)) $meta = [];
            // Decision D-4: approving a self-registered institution completes its onboarding.
            if ($tenant->status === 'pending' && $status === 'active' && ($meta['onboarding_status'] ?? null) === 'pending_approval') {
                $meta['onboarding_status'] = 'completed';
                $meta['approved_by'] = auth()->id();
                $meta['approved_at'] = now()->toIso8601String();
            }
            $meta['platform_status_history'][] = ['from'=>$tenant->status,'to'=>$status,'reason'=>$reason,'actor_id'=>auth()->id(),'at'=>now()->toIso8601String()];
            DB::table('tenant_institutions')->where('id',$id)->update([
                'status'=>$status, 'metadata'=>json_encode($meta), 'updated_at'=>now(),
                'onboarded_at'=>$status === 'active' ? ($tenant->onboarded_at ?? now()) : $tenant->onboarded_at,
                'suspended_at'=>$status === 'suspended' ? now() : ($status === 'active' ? null : $tenant->suspended_at),
            ]);
            Log::warning('platform.tenant.status_changed', ['tenant_id'=>$id,'from'=>$tenant->status,'to'=>$status,'actor_id'=>auth()->id(),'reason'=>$reason]);
        });
    }

    public function deleteIfEmpty(int $id): void
    {
        DB::transaction(function () use ($id) {
            $tenant = DB::table('tenant_institutions')->where('id',$id)->lockForUpdate()->first();
            if (!$tenant) abort(404);
            if ($tenant->status === 'active') throw ValidationException::withMessages(['delete'=>'Deactivate the institution before deleting it.']);
            foreach (Schema::getTableListing() as $table) {
                if ($table === 'tenant_institutions' || !Schema::hasColumn($table, 'tenant_id')) continue;
                if (DB::table($table)->where('tenant_id',$id)->exists()) {
                    throw ValidationException::withMessages(['delete'=>'Institution has associated data in '.$table.'. Deactivate it instead.']);
                }
            }
            DB::table('tenant_institutions')->where('id',$id)->delete();
            Log::warning('platform.tenant.deleted', ['tenant_id'=>$id,'actor_id'=>auth()->id()]);
        });
    }

    public function counts(int $id): array
    {
        return collect(['tenant_domains','tenant_kyc_requirements','tenant_integrations','tenant_number_sequences','tenant_settings'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->where('tenant_id',$id)->count()])->all();
    }
}
