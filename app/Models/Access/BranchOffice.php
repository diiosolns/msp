<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class BranchOffice extends Model
{
    use BelongsToTenant;
    protected $table = 'branch_offices';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'opened_at' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function managerUser(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'manager_user_id'); }
    public function branchUserAssignments(): HasMany { return $this->hasMany(\App\Models\Access\BranchUserAssignment::class, 'branch_id'); }
    public function sysUserRoles(): HasMany { return $this->hasMany(\App\Models\Access\SysUserRole::class, 'branch_id'); }
    public function sysUserPermissions(): HasMany { return $this->hasMany(\App\Models\Access\SysUserPermission::class, 'branch_id'); }
    public function clientProfiles(): HasMany { return $this->hasMany(\App\Models\Clients\ClientProfile::class, 'branch_id'); }
    public function clientGroups(): HasMany { return $this->hasMany(\App\Models\Clients\ClientGroup::class, 'branch_id'); }
    public function loanApplications(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplication::class, 'branch_id'); }
    public function loanAccounts(): HasMany { return $this->hasMany(\App\Models\Loans\LoanAccount::class, 'branch_id'); }
    public function loanDisbursements(): HasMany { return $this->hasMany(\App\Models\Loans\LoanDisbursement::class, 'branch_id'); }
    public function loanRepayments(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRepayment::class, 'branch_id'); }
    public function savingsAccounts(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsAccount::class, 'branch_id'); }
    public function savingsTransactions(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsTransaction::class, 'branch_id'); }
    public function accJournalEntries(): HasMany { return $this->hasMany(\App\Models\Accounting\AccJournalEntry::class, 'branch_id'); }
    public function accAccountBalances(): HasMany { return $this->hasMany(\App\Models\Accounting\AccAccountBalance::class, 'branch_id'); }
    public function accExpenses(): HasMany { return $this->hasMany(\App\Models\Accounting\AccExpense::class, 'branch_id'); }
    public function accBankAccounts(): HasMany { return $this->hasMany(\App\Models\Accounting\AccBankAccount::class, 'branch_id'); }
    public function accCashboxes(): HasMany { return $this->hasMany(\App\Models\Accounting\AccCashboxe::class, 'branch_id'); }
    public function accCashMovements(): HasMany { return $this->hasMany(\App\Models\Accounting\AccCashMovement::class, 'branch_id'); }
    public function payTransactions(): HasMany { return $this->hasMany(\App\Models\Payments\PayTransaction::class, 'branch_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
