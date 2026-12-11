<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccExpense extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_expenses';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'expense_date' => 'immutable_date',
        'amount' => 'decimal:4',
        'tax_amount' => 'decimal:4',
        'paid_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function category(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccExpenseCategory::class, 'category_id'); }
    public function vendor(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccVendor::class, 'vendor_id'); }
    public function paymentAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'payment_account_id'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalEntry::class, 'journal_entry_id'); }
    public function requestedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'requested_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approved_by'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
