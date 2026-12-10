<?php
namespace App\Support;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TenantAccess
{
    public function id(): int
    {
        $id = app(TenantContext::class)->id();
        abort_unless($id !== null, 403, 'No tenant context has been established.');
        return (int) $id;
    }

    public function canManage(?string $permission = null): bool
    {
        $id = $this->id();
        $user = auth()->user();
        if (!$user) return false;

        $member = DB::table('tenant_users')->where('tenant_id', $id)
            ->where('user_id', $user->getAuthIdentifier())
            ->where('status', 'active')->first(['is_owner']);
        if (!$member) return false;
        if ((bool) $member->is_owner) return true;
//dd($user->getAuthIdentifier());
        // Do not infer write authority merely from tenant membership.
        if ($permission === null) return false;

        $code = $permission;
        $denied = DB::table('sys_user_permissions as up')
            ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
            ->where('up.tenant_id', $id)->where('up.user_id', $user->getAuthIdentifier())
            ->where('p.code', $code)->where('up.effect', 'deny')->exists();
        if ($denied) return false;

        $granted = DB::table('sys_user_permissions as up')
            ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
            ->where('up.tenant_id', $id)->where('up.user_id', $user->getAuthIdentifier())
            ->where('p.code', $code)->where('up.effect', 'allow')->exists();
        if ($granted) return true;

        return DB::table('sys_user_roles as ur')
            ->join('sys_role_permissions as rp', function ($join) {
                $join->on('rp.role_id', '=', 'ur.role_id')->on('rp.tenant_id', '=', 'ur.tenant_id');
            })->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.tenant_id', $id)->where('ur.user_id', $user->getAuthIdentifier())
            ->where('p.code', $code)->exists();
    }

    public function manage(string $permission): void
    {
        abort_unless($this->canManage($permission), 403, 'Insufficient permission for this operation.');
    }

    public function record(string $event, string $table, int $id, ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $this->id(), 'actor_user_id' => auth()->id(),
            'action' => $event, 'entity_type' => $table, 'entity_id' => $id,
            'before_values' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'after_values' => $after ? json_encode($after, JSON_THROW_ON_ERROR) : null,
            'ip_address' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 65000),
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
