<?php

namespace App\Models\Savings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SavingsTransaction extends Model
{
    use BelongsToTenant;
    protected $table = 'savings_transactions';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:4',
        'balance_after' => 'decimal:4',
        'fee_amount' => 'decimal:4',
        'value_date' => 'immutable_date',
        'posted_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function savingsAccount(): BelongsTo { return $this->belongsTo(\App\Models\Savings\SavingsAccount::class, 'savings_account_id'); }
    public function paymentTransaction(): BelongsTo { return $this->belongsTo(\App\Models\Payments\PayTransaction::class, 'payment_transaction_id'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalEntry::class, 'journal_entry_id'); }
    public function reversedBy(): BelongsTo { return $this->belongsTo(\App\Models\Savings\SavingsTransaction::class, 'reversed_by_id'); }
    public function initiatedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'initiated_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approved_by'); }
    public function savingsTransactions(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsTransaction::class, 'reversed_by_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
