<?php

namespace App\Services\Clients;

use App\Models\Clients\ClientProfile;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ClientKycWorkflowService
{
    public function __construct(private readonly TenantAccess $access) {}

    public function isOwner(): bool
    {
        return DB::table('tenant_users')->where('tenant_id',$this->access->id())
            ->where('user_id',auth()->id())->where('status','active')->where('is_owner',1)->exists();
    }

    public function candidates(): \Illuminate\Support\Collection
    {
        $userTable = auth()->user()->getTable();
        if (!preg_match('/^[a-z_]+$/i', $userTable)) throw new \LogicException('Invalid user table.');
        $tenant = $this->access->id();
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        // Reviewers are active members who may verify KYC (owners included unless denied).
        return DB::table('tenant_users as tu')->join($userTable.' as u','u.id','=','tu.user_id')
            ->where('tu.tenant_id',$tenant)->where('tu.status','active')
            ->select('tu.user_id as id','tu.is_owner','u.name','u.email')->orderByDesc('tu.is_owner')->orderBy('u.name')->get()
            ->filter(fn ($u) => $resolver->allows($tenant, (int) $u->id, 'clients.kyc.verify'))->values();
    }

    private function assertReviewer(int $id): void
    {
        if (!$this->candidates()->contains('id',$id)) {
            throw ValidationException::withMessages(['reviewer_id'=>'Select an active institution owner or tenant administrator.']);
        }
    }

    private function lockedClient(int $id, ?string $permission = null): ClientProfile
    {
        $client = ClientProfile::query()->where('tenant_id',$this->access->id())->whereKey($id)->lockForUpdate()->firstOrFail();
        // Branch-level check: the actor must hold the permission in the client's branch (PermissionResolver).
        if ($permission !== null) $this->access->manage($permission, $client->branch_id === null ? null : (int) $client->branch_id);
        return $client;
    }

    private function event(ClientProfile $client, string $action, ?string $before, string $after, ?string $notes): void
    {
        DB::table('client_kyc_events')->insert([
            'tenant_id'=>$this->access->id(),'client_id'=>$client->id,'actor_id'=>auth()->id(),
            'action'=>$action,'from_status'=>$before,'to_status'=>$after,'kyc_version'=>$client->kyc_version,
            'notes'=>$notes,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function assertCoreDetails(ClientProfile $client): void
    {
        $hasName = trim((string)$client->business_name) !== '' ||
            (trim((string)$client->first_name) !== '' && trim((string)$client->last_name) !== '');
        if (!$hasName || trim((string)$client->phone)==='') {
            throw ValidationException::withMessages(['client'=>'Client name and primary phone are required before KYC submission.']);
        }
        if (!DB::table('client_contacts')->where('tenant_id',$client->tenant_id)->where('client_id',$client->id)
            ->where('is_emergency',1)->exists()) {
            throw ValidationException::withMessages(['next_of_kin'=>'Add at least one next-of-kin contact before submitting KYC.']);
        }
    }

    public function submit(int $clientId, int $reviewerId): void
    {
        $this->access->manage('clients.update');
        $this->assertReviewer($reviewerId);
        DB::transaction(function() use($clientId,$reviewerId) {
            $client=$this->lockedClient($clientId,'clients.update');
            if (!in_array($client->kyc_status,['pending','rejected','needs_review','approved','verified'],true)) {
                throw ValidationException::withMessages(['client'=>'KYC is already submitted or cannot be submitted.']);
            }
            $this->assertCoreDetails($client);
            $before=$client->kyc_status;
            $client->update(['kyc_status'=>'submitted','kyc_assigned_to'=>$reviewerId,
                'kyc_submitted_by'=>auth()->id(),'kyc_submitted_at'=>now(),
                'kyc_decided_by'=>null,'kyc_decided_at'=>null,'kyc_version'=>($client->kyc_version ?? 0)+1]);
            $this->event($client,'submitted',$before,'submitted','Assigned reviewer ID '.$reviewerId);
        },3);
    }

    public function reassign(int $clientId, int $reviewerId, string $reason): void
    {
        $this->access->manage('clients.kyc.verify');
        if (!$this->isOwner()) abort(403,'Only the institution owner may reassign KYC.');
        $this->assertReviewer($reviewerId);
        DB::transaction(function() use($clientId,$reviewerId,$reason) {
            $client=$this->lockedClient($clientId,'clients.kyc.verify');
            if ($client->kyc_status!=='submitted') throw ValidationException::withMessages(['client'=>'Only submitted KYC may be reassigned.']);
            $old=$client->kyc_assigned_to;
            if ((int)$old===$reviewerId) throw ValidationException::withMessages(['reviewer_id'=>'The selected user is already assigned.']);
            $client->update(['kyc_assigned_to'=>$reviewerId]);
            $this->event($client,'reassigned','submitted','submitted','Reviewer '.$old.' -> '.$reviewerId.'. '.$reason);
        },3);
    }

    public function decide(int $clientId, array $data): int
    {
        $this->access->manage('clients.kyc.verify');
        return DB::transaction(function() use($clientId,$data) {
            $client=$this->lockedClient($clientId,'clients.kyc.verify');
            if ($client->kyc_status!=='submitted') throw ValidationException::withMessages(['client'=>'KYC must be submitted before a decision.']);
            $owner=$this->isOwner();
            $actor=(int)auth()->id();
            if (!$owner && (int)$client->kyc_assigned_to!==$actor) abort(403,'This KYC is assigned to another reviewer.');
            if (!$owner && ((int)$client->kyc_submitted_by===$actor || (int)$client->registered_by===$actor)) abort(403,'The client creator or KYC submitter cannot approve their own KYC.');
            $override = $owner && ((int)$client->kyc_submitted_by===$actor || (int)$client->registered_by===$actor || (int)$client->kyc_assigned_to!==$actor);
            if ($override && mb_strlen(trim((string)($data['override_reason']??'')))<10) {
                throw ValidationException::withMessages(['override_reason'=>'Owner self-approval or override requires a reason of at least 10 characters.']);
            }
            if ($data['decision']==='approved') {
                $this->assertCoreDetails($client);
                $verified=DB::table('client_documents')->where('tenant_id',$client->tenant_id)->where('client_id',$client->id)
                    ->where('status','verified')->whereIn('document_type',['national_id','passport','driving_license','voter_id','business_registration','National ID','Passport','Driving Licence','Business Registration'])->whereNotNull('verified_by')->whereNotNull('verified_at')
                    ->where(function($q){$q->whereNull('expires_at')->orWhereDate('expires_at','>=',today());})->exists();
                if (!$verified) throw ValidationException::withMessages(['documents'=>'At least one verified, unexpired identity document is required for KYC approval.']);
            }
            $reviewId=DB::table('client_kyc_reviews')->insertGetId([
                'tenant_id'=>$client->tenant_id,'client_id'=>$client->id,'review_type'=>$data['review_type'],
                'risk_score'=>$data['risk_score']??null,'findings'=>$data['findings'],
                'decision'=>$data['decision'],'reviewed_by'=>$actor,'reviewed_at'=>now(),
                'next_review_at'=>$data['next_review_at']??null,'created_at'=>now(),'updated_at'=>now(),
            ]);
            $new=$data['decision']==='approved'?'approved':($data['decision']==='rejected'?'rejected':'needs_review');
            $update=['kyc_status'=>$new,'kyc_decided_by'=>$actor,'kyc_decided_at'=>now(),'kyc_assigned_to'=>null];
            if ($new==='approved' && $client->status==='pending') $update['status']='active';
            $client->update($update);
            $this->event($client,'decision','submitted',$new,$data['findings'].($override?' | OWNER OVERRIDE: '.$data['override_reason']:''));
            return $reviewId;
        },3);
    }

    public function verifyDocument(int $clientId,int $documentId,string $decision,string $notes): void
    {
        $this->access->manage('clients.kyc.verify');
        DB::transaction(function() use($clientId,$documentId,$decision,$notes) {
            $client=$this->lockedClient($clientId,'clients.kyc.verify');
            if ($client->kyc_status!=='submitted') throw ValidationException::withMessages(['client'=>'Submit KYC before verifying documents.']);
            if (!$this->isOwner() && (int)$client->kyc_assigned_to!==(int)auth()->id()) abort(403);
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
}
