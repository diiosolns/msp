<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PlatformDomainService
{
    public function find(int $id): object
    {
        return DB::table('tenant_domains')->where('id',$id)->first() ?? abort(404);
    }
    public function list(array $filters)
    {
        return DB::table('tenant_domains as d')->join('tenant_institutions as t','t.id','=','d.tenant_id')
            ->select('d.*','t.legal_name')
            ->selectSub(DB::table('tenant_domains as s')->selectRaw('COUNT(*)')->whereColumn('s.domain','d.domain'), 'shared_count')
            ->when($filters['search'] ?? null, fn ($q,$s) => $q->where('d.domain','like','%'.$s.'%'))
            ->when($filters['tenant_id'] ?? null, fn ($q,$v) => $q->where('d.tenant_id',$v))
            ->when($filters['status'] ?? null, fn ($q,$v) => $q->where('d.status',$v))
            ->orderByDesc('d.id')->paginate(20)->withQueryString();
    }
    /** Other institutions that list the same domain. */
    public function sharedWith(object $domain)
    {
        return DB::table('tenant_domains as d')->join('tenant_institutions as t','t.id','=','d.tenant_id')
            ->where('d.domain',$domain->domain)->where('d.id','!=',$domain->id)
            ->orderBy('t.legal_name')->get(['d.id','d.tenant_id','d.status','d.verified_at','t.legal_name']);
    }
    public function normalize(string $domain): string
    {
        $domain = strtolower(rtrim(trim($domain), '.'));
        if (str_contains($domain,'://') || str_contains($domain,'/') || !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',$domain)) {
            throw ValidationException::withMessages(['domain'=>'Enter a valid hostname, without a protocol, path or port.']);
        }
        return $domain;
    }
    public function save(array $data, ?int $id = null): int
    {
        return DB::transaction(function () use ($data,$id) {
            $domain = $this->normalize($data['domain']);
            $tenantId = (int) $data['tenant_id'];
            if (!DB::table('tenant_institutions')->where('id',$tenantId)->exists()) abort(404);
            if (in_array($domain, \App\Http\Middleware\ResolveTenant::centralHosts(), true)) {
                // Phase 9F: the shared application address can never become one institution's domain, or every
                // member of every other institution is refused there.
                throw ValidationException::withMessages(['domain'=>'This is the main application address (APP_URL / CENTRAL_DOMAINS). It cannot be an institution domain.']);
            }
            // Phase 9G: a domain may be shared by several institutions (ResolveTenant then picks the signed-in user's
            // own institution); one institution still lists a domain only once.
            if (DB::table('tenant_domains')->where('tenant_id',$tenantId)->where('domain',$domain)->when($id, fn ($q)=>$q->where('id','!=',$id))->exists()) {
                throw ValidationException::withMessages(['domain'=>'This institution already has this domain.']);
            }
            $existing = $id ? $this->find($id) : null;
            if ($existing && $existing->tenant_id != $tenantId) throw ValidationException::withMessages(['tenant_id'=>'Cannot transfer an existing domain between institutions.']);
            $isPrimary = (bool) ($data['is_primary'] ?? false);
            if ($isPrimary) DB::table('tenant_domains')->where('tenant_id',$tenantId)->when($id,fn($q)=>$q->where('id','!=',$id))->update(['is_primary'=>false,'updated_at'=>now()]);
            $values = ['tenant_id'=>$tenantId,'domain'=>$domain,'is_primary'=>$isPrimary,
                'status'=>$existing && $existing->domain === $domain ? $existing->status : 'pending',
                'verified_at'=>$existing && $existing->domain === $domain ? $existing->verified_at : null,
                'updated_at'=>now()];
            if ($id) DB::table('tenant_domains')->where('id',$id)->update($values);
            else $id = (int) DB::table('tenant_domains')->insertGetId($values + ['created_at'=>now()]);
            Log::notice('platform.domain.saved',['domain_id'=>$id,'tenant_id'=>$tenantId,'actor_id'=>auth()->id()]);
            return (int) $id;
        });
    }
    public function markVerified(int $id): void
    {
        DB::transaction(function () use ($id) {
            $this->find($id);
            DB::table('tenant_domains')->where('id',$id)->update(['verified_at'=>now(),'status'=>'active','updated_at'=>now()]);
            Log::warning('platform.domain.manually_verified',['domain_id'=>$id,'actor_id'=>auth()->id()]);
        });
    }
    public function destroy(int $id): void
    {
        DB::transaction(function () use ($id) {
            $domain = $this->find($id);
            if ($domain->is_primary) throw ValidationException::withMessages(['delete'=>'Assign another primary domain before deleting this one.']);
            DB::table('tenant_domains')->where('id',$id)->delete();
            Log::warning('platform.domain.deleted',['domain_id'=>$id,'actor_id'=>auth()->id()]);
        });
    }
}
