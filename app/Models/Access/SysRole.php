<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SysRole extends Model
{
    use BelongsToTenant;
    protected $table = 'sys_roles';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'is_system' => 'boolean',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function sysRolePermissions(): HasMany { return $this->hasMany(\App\Models\Access\SysRolePermission::class, 'role_id'); }
    public function sysUserRoles(): HasMany { return $this->hasMany(\App\Models\Access\SysUserRole::class, 'role_id'); }
    public function sysApprovalLimits(): HasMany { return $this->hasMany(\App\Models\Access\SysApprovalLimit::class, 'role_id'); }
}
