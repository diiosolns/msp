<?php

namespace App\Models\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class PayTransaction extends Model
{
    use BelongsToTenant;
    protected $table = 'pay_transactions';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'initiated_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'raw_metadata' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function method(): BelongsTo { return $this->belongsTo(\App\Models\Payments\PayMethod::class, 'method_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function loanDisbursements(): HasMany { return $this->hasMany(\App\Models\Loans\LoanDisbursement::class, 'payment_transaction_id'); }
    public function loanRepayments(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRepayment::class, 'payment_transaction_id'); }
    public function loanRecoveries(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRecovery::class, 'payment_transaction_id'); }
    public function savingsTransactions(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsTransaction::class, 'payment_transaction_id'); }
    public function payRefunds(): HasMany { return $this->hasMany(\App\Models\Payments\PayRefund::class, 'payment_transaction_id'); }
    public function payReconciliationLines(): HasMany { return $this->hasMany(\App\Models\Payments\PayReconciliationLine::class, 'payment_transaction_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
