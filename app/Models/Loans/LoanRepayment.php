<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanRepayment extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_repayments';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:4',
        'received_at' => 'immutable_datetime',
        'value_date' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function loan(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanAccount::class, 'loan_id'); }
    public function paymentTransaction(): BelongsTo { return $this->belongsTo(\App\Models\Payments\PayTransaction::class, 'payment_transaction_id'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalEntry::class, 'journal_entry_id'); }
    public function receivedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'received_by'); }
    public function reversedByRepayment(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanRepayment::class, 'reversed_by_repayment_id'); }
    public function loanRepayments(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRepayment::class, 'reversed_by_repayment_id'); }
    public function loanRepaymentAllocations(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRepaymentAllocation::class, 'repayment_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
