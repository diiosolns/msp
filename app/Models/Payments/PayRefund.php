<?php

namespace App\Models\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class PayRefund extends Model
{
    use BelongsToTenant;
    protected $table = 'pay_refunds';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:2',
        'processed_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function paymentTransaction(): BelongsTo { return $this->belongsTo(\App\Models\Payments\PayTransaction::class, 'payment_transaction_id'); }
    public function requestedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'requested_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approved_by'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
