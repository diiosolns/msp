<?php

declare(strict_types=1);

namespace App\Support\Ui;

use Illuminate\Support\Facades\DB;

/**
 * Phase 9D: one place for what the navbar and sidebar show about the signed-in person: the institution being
 * worked in, the role label, initials and the profile photo / institution logo URLs. Both partials used to
 * resolve the institution differently, so the sidebar could show "No Role Assigned" for an owner whose navbar
 * showed the institution correctly.
 */
final class ViewerIdentity
{
    /** @var array<string, object|null> */
    private static array $tenants = [];

    /** The institution the viewer is working in: the resolved one if they belong to it, else the selected or only membership. */
    public static function tenant(?object $viewer, mixed $resolved = null): ?object
    {
        if (!$viewer) return null;
        $userId = (int) $viewer->getAuthIdentifier();
        $memberships = DB::table('tenant_users')->where('user_id', $userId)->where('status', 'active')->pluck('tenant_id')->map(fn ($id) => (int) $id);
        $candidates = [data_get($resolved, 'id'), request()->attributes->get('tenant')?->id ?? null,
            session('active_tenant_id'), session('current_tenant_id'), session('tenant_id')];
        $tenantId = null;
        foreach ($candidates as $candidate) {
            if (is_numeric($candidate) && $memberships->contains((int) $candidate)) { $tenantId = (int) $candidate; break; }
        }
        if (!$tenantId && $memberships->count() === 1) $tenantId = $memberships->first();
        if (!$tenantId) return null;
        return self::$tenants[$userId . ':' . $tenantId] ??= DB::table('tenant_institutions')->where('id', $tenantId)->first();
    }

    public static function roleLabel(?object $viewer, ?object $tenant, string $mode): string
    {
        if (!$viewer) return 'No Role Assigned';
        if ($mode === 'platform') {
            $roles = app(\App\Services\Access\PlatformPermissionResolver::class)->roles((int) $viewer->getAuthIdentifier());
            return $roles !== [] ? implode(', ', $roles) : 'Platform Administrator';
        }
        if (!$tenant) return 'No Role Assigned';
        $roles = DB::table('sys_user_roles as ur')->join('sys_roles as r', fn ($j) => $j->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id'))
            ->where('ur.user_id', $viewer->getAuthIdentifier())->where('ur.tenant_id', $tenant->id)->distinct()->pluck('r.name');
        if ($roles->isNotEmpty()) return $roles->implode(', ');
        $owner = DB::table('tenant_users')->where('tenant_id', $tenant->id)->where('user_id', $viewer->getAuthIdentifier())
            ->where('status', 'active')->where('is_owner', 1)->exists();
        return $owner ? 'Institution Owner' : 'No Role Assigned';
    }

    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name)) ?: [];
        $out = collect($parts)->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
        return $out !== '' ? $out : 'U';
    }

    /** URL of the person's profile photo, or null (show initials). */
    public static function avatarUrl(?object $user): ?string
    {
        $path = $user->avatar_path ?? null;
        return $path ? route('media.avatar', ['user' => $user->id, 'v' => substr(sha1((string) $path), 0, 8)]) : null;
    }

    /** URL of the institution's logo, or null. */
    public static function logoUrl(?object $tenant): ?string
    {
        $path = $tenant->logo_path ?? null;
        return $path ? route('media.logo', ['tenant' => $tenant->id, 'v' => substr(sha1((string) $path), 0, 8)]) : null;
    }
}
