<?php

namespace App\Models\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class PayReconciliation extends Model
{
    use BelongsToTenant;
    protected $table = 'pay_reconciliations';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'reconciliation_date' => 'immutable_date',
        'expected_amount' => 'decimal:4',
        'settled_amount' => 'decimal:4',
        'difference' => 'decimal:4',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function preparedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'prepared_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approved_by'); }
    public function payReconciliationLines(): HasMany { return $this->hasMany(\App\Models\Payments\PayReconciliationLine::class, 'reconciliation_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
