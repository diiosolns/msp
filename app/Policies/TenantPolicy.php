<?php
namespace App\Policies;

use Illuminate\Contracts\Auth\Authenticatable;

/** Institutions are administered on platform routes by active platform administrators only. */
class TenantPolicy
{
    private function platform(Authenticatable $user): bool
    {
        return method_exists($user, 'isPlatformAdmin') && $user->isPlatformAdmin() && ($user->status ?? 'active') === 'active';
    }
    public function viewAny(Authenticatable $user): bool { return $this->platform($user); }
    public function view(Authenticatable $user, object $record): bool { return $this->platform($user); }
    public function create(Authenticatable $user): bool { return $this->platform($user); }
    public function update(Authenticatable $user, object $record): bool { return $this->platform($user); }
    public function delete(Authenticatable $user, object $record): bool { return false; }
}
