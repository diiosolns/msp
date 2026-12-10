<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ChartOfAccount extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_chart_of_accounts';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'is_control_account' => 'boolean',
        'allow_manual_posting' => 'boolean',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function parentAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'parent_account_id'); }
    public function loanProductFees(): HasMany { return $this->hasMany(\App\Models\Loans\LoanProductFee::class, 'gl_account_id'); }
    public function accChartOfAccounts(): HasMany { return $this->hasMany(\App\Models\Accounting\ChartOfAccount::class, 'parent_account_id'); }
    public function accJournalLines(): HasMany { return $this->hasMany(\App\Models\Accounting\AccJournalLine::class, 'account_id'); }
    public function accAccountBalances(): HasMany { return $this->hasMany(\App\Models\Accounting\AccAccountBalance::class, 'account_id'); }
    public function accGlMappings(): HasMany { return $this->hasMany(\App\Models\Accounting\AccGlMapping::class, 'debit_account_id'); }
    public function accGlMappingsRecords(): HasMany { return $this->hasMany(\App\Models\Accounting\AccGlMapping::class, 'credit_account_id'); }
    public function accExpenseCategories(): HasMany { return $this->hasMany(\App\Models\Accounting\AccExpenseCategory::class, 'gl_account_id'); }
    public function accExpenses(): HasMany { return $this->hasMany(\App\Models\Accounting\AccExpense::class, 'payment_account_id'); }
    public function accBankAccounts(): HasMany { return $this->hasMany(\App\Models\Accounting\AccBankAccount::class, 'gl_account_id'); }
    public function accCashboxes(): HasMany { return $this->hasMany(\App\Models\Accounting\AccCashboxe::class, 'gl_account_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
