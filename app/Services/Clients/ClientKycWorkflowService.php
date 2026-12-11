<?php

namespace App\Services\Clients;

use App\Models\Clients\ClientProfile;
use App\Services\Access\PermissionResolver;
use App\Support\TenantAccess;
use App\Support\TenantPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Client KYC lifecycle (docs/V1_CLIENTS_KYC_LENDING.md §2):
 *
 *   pending ──submit──▶ submitted ──decide──▶ approved | needs_review (returned) | rejected
 *   needs_review / rejected / approved / verified ──submit──▶ submitted   (resubmission, periodic review)
 *   submitted / approved / verified / needs_review ──material change──▶ pending   (invalidate)
 *
 * Every transition increments kyc_version (except reviewer-only actions on documents) and is recorded in
 * client_kyc_events. Reviewer actions carry the kyc_version the reviewer saw; a different current version
 * means the record changed meanwhile and the action is refused (stale decision).
 * Legacy "verified" (kyc_version 0) is preserved until a material change or a new submission.
 */
final class ClientKycWorkflowService
{
    public const DECIDABLE = ['approved', 'rejected', 'needs_review'];
    public const RESUBMITTABLE = ['pending', 'rejected', 'needs_review', 'approved', 'verified'];

    public function __construct(private readonly TenantAccess $access) {}

    public function isOwner(): bool
    {
        return $this->access->isOwner();
    }

    /** Active members holding clients.kyc.verify (in the client's branch when given). */
    public function candidates(?int $branchId = null): \Illuminate\Support\Collection
    {
        $userTable = auth()->user()->getTable();
        if (!preg_match('/^[a-z_]+$/i', $userTable)) throw new \LogicException('Invalid user table.');
        $tenant = $this->access->id();
        $resolver = app(PermissionResolver::class);
        return DB::table('tenant_users as tu')->join($userTable.' as u','u.id','=','tu.user_id')
            ->where('tu.tenant_id',$tenant)->where('tu.status','active')->where('u.status','active')
            ->select('tu.user_id as id','tu.is_owner','u.name','u.email')->orderByDesc('tu.is_owner')->orderBy('u.name')->get()
            ->filter(fn ($u) => $resolver->allows($tenant, (int) $u->id, 'clients.kyc.verify', $branchId))->values();
    }

    /** Reviewers selectable for this client: hold the permission in its branch and are independent of the maker. */
    public function reviewersFor(ClientProfile $client): \Illuminate\Support\Collection
    {
        $actor = (int) auth()->id();
        $override = TenantPolicy::kycOwnerOverride((int) $client->tenant_id);
        return $this->candidates($client->branch_id === null ? null : (int) $client->branch_id)
            ->filter(fn ($u) => ((int) $u->id !== $actor && (int) $u->id !== (int) $client->registered_by)
                || ($override && (bool) $u->is_owner))->values();
    }

    private function assertReviewer(ClientProfile $client, int $id): void
    {
        if (!$this->reviewersFor($client)->contains('id', $id)) {
            throw ValidationException::withMessages(['reviewer_id' =>
                'Select an active reviewer who may verify KYC in this branch and who did not register or submit this client.']);
        }
    }

    private function lockedClient(int $id, ?string $permission = null): ClientProfile
    {
        $client = ClientProfile::query()->where('tenant_id',$this->access->id())->whereKey($id)->lockForUpdate()->firstOrFail();
        // Branch-level check: the actor must hold the permission in the client's branch (PermissionResolver).
        if ($permission !== null) $this->access->manage($permission, $client->branch_id === null ? null : (int) $client->branch_id);
        return $client;
    }

    private function assertVersion(ClientProfile $client, mixed $expected): void
    {
        if ($expected === null || (string) $expected === '' || (int) $expected !== (int) ($client->kyc_version ?? 0)) {
            throw ValidationException::withMessages(['kyc_version' =>
                'This KYC record changed after you opened it (version '.(int) ($client->kyc_version ?? 0).'). Reload and review again.']);
        }
    }

    private function event(ClientProfile $client, string $action, ?string $before, string $after, ?string $notes): void
    {
        DB::table('client_kyc_events')->insert([
            'tenant_id'=>$client->tenant_id,'client_id'=>$client->id,'actor_id'=>auth()->id(),
            'action'=>$action,'from_status'=>$before,'to_status'=>$after,'kyc_version'=>$client->kyc_version,
            'notes'=>$notes === null ? null : mb_substr($notes, 0, 60000),'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function assertCoreDetails(ClientProfile $client): void
    {
        $hasName = $client->client_type === 'business'
            ? trim((string)$client->business_name) !== ''
            : (trim((string)$client->first_name) !== '' && trim((string)$client->last_name) !== '');
        if (!$hasName || trim((string)$client->phone)==='') {
            throw ValidationException::withMessages(['client'=>'Client name and primary phone are required before KYC submission.']);
        }
        if (!DB::table('client_contacts')->where('tenant_id',$client->tenant_id)->where('client_id',$client->id)
            ->where('is_emergency',1)->exists()) {
            throw ValidationException::withMessages(['next_of_kin'=>'Add at least one next-of-kin contact before submitting KYC.']);
        }
    }

    /** Whether the actor may decide this submission, and whether doing so is an owner override. */
    private function decisionAuthority(ClientProfile $client): bool
    {
        $actor = (int) auth()->id();
        $owner = $this->isOwner();
        $selfMade = (int) $client->kyc_submitted_by === $actor || (int) $client->registered_by === $actor;
        $notAssignee = (int) $client->kyc_assigned_to !== $actor;
        if (!$selfMade && !$notAssignee) return false;
        if (!$owner || !TenantPolicy::kycOwnerOverride((int) $client->tenant_id)) {
            if ($notAssignee) abort(403, 'This KYC is assigned to another reviewer.');
            abort(403, 'The client creator or KYC submitter cannot decide their own KYC.');
        }
        return true;
    }

    public function submit(int $clientId, int $reviewerId): void
    {
        $this->access->manage('clients.update');
        DB::transaction(function() use($clientId,$reviewerId) {
            $client=$this->lockedClient($clientId,'clients.update');
            if (!in_array($client->kyc_status, self::RESUBMITTABLE, true)) {
                throw ValidationException::withMessages(['client'=>'KYC is already submitted or cannot be submitted.']);
            }
            $this->assertReviewer($client, $reviewerId);
            $this->assertCoreDetails($client);
            $before=$client->kyc_status;
            $client->update(['kyc_status'=>'submitted','kyc_assigned_to'=>$reviewerId,
                'kyc_submitted_by'=>auth()->id(),'kyc_submitted_at'=>now(),
                'kyc_decided_by'=>null,'kyc_decided_at'=>null,'kyc_version'=>($client->kyc_version ?? 0)+1]);
            $this->event($client, in_array($before, ['pending'], true) ? 'submitted' : 'resubmitted', $before, 'submitted',
                'Assigned reviewer ID '.$reviewerId);
        },3);
    }

    public function reassign(int $clientId, int $reviewerId, string $reason, mixed $expectedVersion = null): void
    {
        $this->access->manage('clients.kyc.verify');
        if (!$this->isOwner()) abort(403,'Only the institution owner may reassign KYC.');
        DB::transaction(function() use($clientId,$reviewerId,$reason,$expectedVersion) {
            $client=$this->lockedClient($clientId,'clients.kyc.verify');
            if ($client->kyc_status!=='submitted') throw ValidationException::withMessages(['client'=>'Only submitted KYC may be reassigned.']);
            if ($expectedVersion !== null) $this->assertVersion($client, $expectedVersion);
            $old=$client->kyc_assigned_to;
            if ((int)$old===$reviewerId) throw ValidationException::withMessages(['reviewer_id'=>'The selected user is already assigned.']);
            // The submitter is checked against the original submitter, not the owner performing the reassignment.
            $candidates = $this->candidates($client->branch_id === null ? null : (int) $client->branch_id)
                ->filter(fn ($u) => ((int) $u->id !== (int) $client->kyc_submitted_by && (int) $u->id !== (int) $client->registered_by)
                    || ((bool) $u->is_owner && TenantPolicy::kycOwnerOverride((int) $client->tenant_id)));
            if (!$candidates->contains('id', $reviewerId)) {
                throw ValidationException::withMessages(['reviewer_id' => 'Select an independent reviewer who may verify KYC in this branch.']);
            }
            // A reassignment is a new review assignment: earlier screens of the old reviewer become stale.
            $client->update(['kyc_assigned_to'=>$reviewerId,'kyc_version'=>($client->kyc_version ?? 0)+1]);
            $this->event($client,'reassigned','submitted','submitted','Reviewer '.$old.' -> '.$reviewerId.'. '.$reason);
        },3);
    }

    public function decide(int $clientId, array $data): int
    {
        $this->access->manage('clients.kyc.verify');
        if (!in_array($data['decision'] ?? null, self::DECIDABLE, true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid KYC decision.']);
        }
        return DB::transaction(function() use($clientId,$data) {
            $client=$this->lockedClient($clientId,'clients.kyc.verify');
            if ($client->kyc_status!=='submitted') throw ValidationException::withMessages(['client'=>'KYC must be submitted before a decision.']);
            $this->assertVersion($client, $data['kyc_version'] ?? null);
            $actor=(int)auth()->id();
            $override = $this->decisionAuthority($client);
            if ($override && mb_strlen(trim((string)($data['override_reason']??'')))<10) {
                throw ValidationException::withMessages(['override_reason'=>'Owner self-approval or override requires a reason of at least 10 characters.']);
            }
            if ($data['decision']==='approved') {
                $this->assertCoreDetails($client);
                $unmet = KycRequirements::unmet((int) $client->tenant_id, (int) $client->id);
                if ($unmet !== []) throw ValidationException::withMessages(['documents'=>implode(' ', $unmet)]);
            }
            $reviewId=DB::table('client_kyc_reviews')->insertGetId([
                'tenant_id'=>$client->tenant_id,'client_id'=>$client->id,'review_type'=>$data['review_type'],
                'risk_score'=>$data['risk_score']??null,'findings'=>$data['findings'],
                'decision'=>$data['decision'],'reviewed_by'=>$actor,'reviewed_at'=>now(),
                'next_review_at'=>$data['next_review_at']??null,'created_at'=>now(),'updated_at'=>now(),
            ]);
            $new=$data['decision'];
            $update=['kyc_status'=>$new,'kyc_decided_by'=>$actor,'kyc_decided_at'=>now(),'kyc_assigned_to'=>null,
                'kyc_version'=>($client->kyc_version ?? 0)+1];
            if ($new==='approved' && $client->status==='pending') $update['status']='active';
            $client->update($update);
            $action = ['approved' => 'approved', 'rejected' => 'rejected', 'needs_review' => 'returned'][$new];
            $this->event($client,$action,'submitted',$new,$data['findings'].($override?' | OWNER OVERRIDE: '.$data['override_reason']:''));
            return $reviewId;
        },3);
    }

    public function verifyDocument(int $clientId,int $documentId,string $decision,string $notes, mixed $expectedVersion = null): void
    {
        $this->access->manage('clients.kyc.verify');
        if (!in_array($decision, ['verified', 'rejected'], true)) throw ValidationException::withMessages(['decision' => 'Invalid document decision.']);
        DB::transaction(function() use($clientId,$documentId,$decision,$notes,$expectedVersion) {
            $client=$this->lockedClient($clientId,'clients.kyc.verify');
            if ($client->kyc_status!=='submitted') throw ValidationException::withMessages(['client'=>'Submit KYC before verifying documents.']);
            $this->assertVersion($client, $expectedVersion);
            $this->decisionAuthority($client);
            $doc=DB::table('client_documents')->where('tenant_id',$client->tenant_id)->where('client_id',$client->id)
                ->where('id',$documentId)->lockForUpdate()->first();
            abort_unless($doc,404);
            if ($decision==='verified' && ($doc->storage_disk !== 'local' || !$doc->storage_path || !Storage::disk('local')->exists($doc->storage_path))) {
                throw ValidationException::withMessages(['document'=>'The identity document file is missing or unavailable for verification.']);
            }
            if ($decision==='verified' && $doc->expires_at && $doc->expires_at < today()->toDateString()) {
                throw ValidationException::withMessages(['document'=>'Expired documents cannot be verified.']);
            }
            DB::table('client_documents')->where('id',$doc->id)->where('tenant_id',$client->tenant_id)->update([
                'status'=>$decision,'verified_by'=>$decision==='verified'?auth()->id():null,
                'verified_at'=>$decision==='verified'?now():null,'updated_at'=>now(),
            ]);
            $this->event($client,'document_'.$decision,'submitted','submitted','Document #'.$documentId.': '.$notes);
        },3);
    }

    /**
     * Material change to the profile, contacts, address/employment or documents: any review in progress or
     * completed no longer describes the client. Must run inside the caller's transaction, after the change.
     * Returns the new status. Rejected records stay rejected (a new submission is needed anyway).
     */
    public static function invalidate(int $tenantId, int $clientId, string $action, string $reason): string
    {
        $client = DB::table('client_profiles')->where('tenant_id', $tenantId)->where('id', $clientId)->lockForUpdate()
            ->first(['kyc_status', 'kyc_version']);
        if (!$client) return '';
        $from = (string) $client->kyc_status;
        $to = in_array($from, ['submitted', 'approved', 'verified', 'needs_review'], true) ? 'pending' : $from;
        $version = (int) ($client->kyc_version ?? 0) + 1;
        $update = ['kyc_status' => $to, 'kyc_version' => $version, 'updated_at' => now()];
        if ($to !== $from) $update += ['kyc_assigned_to' => null, 'kyc_decided_by' => null, 'kyc_decided_at' => null];
        DB::table('client_profiles')->where('tenant_id', $tenantId)->where('id', $clientId)->update($update);
        DB::table('client_kyc_events')->insert([
            'tenant_id' => $tenantId, 'client_id' => $clientId, 'actor_id' => auth()->id(), 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'kyc_version' => $version,
            'notes' => $reason.($to !== $from ? ' KYC must be resubmitted.' : ''), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $to;
    }
}
