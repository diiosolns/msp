<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class SysPermission extends Model
{
    protected $table = 'sys_permissions';
    protected $guarded = ['id'];

    public function sysRolePermissions(): HasMany { return $this->hasMany(\App\Models\Access\SysRolePermission::class, 'permission_id'); }
    public function sysUserPermissions(): HasMany { return $this->hasMany(\App\Models\Access\SysUserPermission::class, 'permission_id'); }
}
