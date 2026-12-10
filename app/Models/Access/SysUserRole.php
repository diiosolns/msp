<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SysUserRole extends Model
{
    use BelongsToTenant;
    protected $table = 'sys_user_roles';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'assigned_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function user(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'user_id'); }
    public function role(): BelongsTo { return $this->belongsTo(\App\Models\Access\SysRole::class, 'role_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function assignedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'assigned_by'); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
