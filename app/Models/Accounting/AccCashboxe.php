<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccCashboxe extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_cashboxes';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'opening_balance' => 'decimal:4',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function glAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'gl_account_id'); }
    public function custodianUser(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'custodian_user_id'); }
    public function accCashMovements(): HasMany { return $this->hasMany(\App\Models\Accounting\AccCashMovement::class, 'cashbox_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
