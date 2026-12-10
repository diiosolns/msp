<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SysRolePermission extends Model
{
    use BelongsToTenant;
    protected $table = 'sys_role_permissions';
    protected $guarded = ['id'];

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function role(): BelongsTo { return $this->belongsTo(\App\Models\Access\SysRole::class, 'role_id'); }
    public function permission(): BelongsTo { return $this->belongsTo(\App\Models\Access\SysPermission::class, 'permission_id'); }
}
