<?php

namespace App\Models\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class PayReconciliationLine extends Model
{
    use BelongsToTenant;
    protected $table = 'pay_reconciliation_lines';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'provider_amount' => 'decimal:4',
        'internal_amount' => 'decimal:4',
        'difference' => 'decimal:4',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function reconciliation(): BelongsTo { return $this->belongsTo(\App\Models\Payments\PayReconciliation::class, 'reconciliation_id'); }
    public function paymentTransaction(): BelongsTo { return $this->belongsTo(\App\Models\Payments\PayTransaction::class, 'payment_transaction_id'); }
}
