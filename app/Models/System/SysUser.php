<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

class SysUser extends Authenticatable
{
    protected $table = 'sys_users';
    protected $hidden = ['password', 'remember_token'];
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'email_verified_at' => 'immutable_datetime',
        'password_changed_at' => 'immutable_datetime',
        'is_platform_admin' => 'boolean',
        'last_login_at' => 'immutable_datetime',
        'password' => 'hashed',
    ]; }

    /** Decision D-41: the system identity (status "system") is never edited or deleted through the application. */
    protected static function booted(): void
    {
        $refuse = static function ($user): void {
            if ($user->getOriginal('status') === \App\Services\Scheduling\SystemIdentity::STATUS) {
                throw \Illuminate\Validation\ValidationException::withMessages(['user' => 'The system identity used by scheduled tasks cannot be changed.']);
            }
        };
        static::updating($refuse);
        static::deleting($refuse);
    }

    public function tenantUsers(): HasMany { return $this->hasMany(\App\Models\Tenancy\TenantUser::class, 'user_id'); }
    public function tenantSettings(): HasMany { return $this->hasMany(\App\Models\Tenancy\TenantSetting::class, 'updated_by'); }
    public function branchOffices(): HasMany { return $this->hasMany(\App\Models\Access\BranchOffice::class, 'manager_user_id'); }
    public function branchUserAssignments(): HasMany { return $this->hasMany(\App\Models\Access\BranchUserAssignment::class, 'user_id'); }
    public function sysUserRoles(): HasMany { return $this->hasMany(\App\Models\Access\SysUserRole::class, 'user_id'); }
    public function sysUserRolesRecords(): HasMany { return $this->hasMany(\App\Models\Access\SysUserRole::class, 'assigned_by'); }
    public function sysUserPermissions(): HasMany { return $this->hasMany(\App\Models\Access\SysUserPermission::class, 'user_id'); }
    public function sysApprovalLimits(): HasMany { return $this->hasMany(\App\Models\Access\SysApprovalLimit::class, 'user_id'); }
    public function clientProfiles(): HasMany { return $this->hasMany(\App\Models\Clients\ClientProfile::class, 'registered_by'); }
    public function clientDocuments(): HasMany { return $this->hasMany(\App\Models\Clients\ClientDocument::class, 'verified_by'); }
    public function loanApplications(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplication::class, 'assigned_officer_id'); }
    public function loanApplicationDocuments(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplicationDocument::class, 'uploaded_by'); }
    public function loanApplicationDocumentsRecords(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplicationDocument::class, 'verified_by'); }
    public function loanAppraisals(): HasMany { return $this->hasMany(\App\Models\Loans\LoanAppraisal::class, 'officer_id'); }
    public function loanApprovals(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApproval::class, 'approver_user_id'); }
    public function loanDisbursements(): HasMany { return $this->hasMany(\App\Models\Loans\LoanDisbursement::class, 'initiated_by'); }
    public function loanDisbursementsRecords(): HasMany { return $this->hasMany(\App\Models\Loans\LoanDisbursement::class, 'approved_by'); }
    public function loanRepayments(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRepayment::class, 'received_by'); }
    public function loanPenalties(): HasMany { return $this->hasMany(\App\Models\Loans\LoanPenalty::class, 'waived_by'); }
    public function loanReschedules(): HasMany { return $this->hasMany(\App\Models\Loans\LoanReschedule::class, 'requested_by'); }
    public function loanReschedulesRecords(): HasMany { return $this->hasMany(\App\Models\Loans\LoanReschedule::class, 'approved_by'); }
    public function loanCollectionCases(): HasMany { return $this->hasMany(\App\Models\Loans\LoanCollectionCase::class, 'assigned_to'); }
    public function loanCollectionActions(): HasMany { return $this->hasMany(\App\Models\Loans\LoanCollectionAction::class, 'performed_by'); }
    public function loanWriteOffs(): HasMany { return $this->hasMany(\App\Models\Loans\LoanWriteOff::class, 'requested_by'); }
    public function loanWriteOffsRecords(): HasMany { return $this->hasMany(\App\Models\Loans\LoanWriteOff::class, 'approved_by'); }
    public function savingsTransactions(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsTransaction::class, 'initiated_by'); }
    public function savingsTransactionsRecords(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsTransaction::class, 'approved_by'); }
    public function accFiscalYears(): HasMany { return $this->hasMany(\App\Models\Accounting\AccFiscalYear::class, 'closed_by'); }
    public function accFiscalPeriods(): HasMany { return $this->hasMany(\App\Models\Accounting\AccFiscalPeriod::class, 'closed_by'); }
    public function accJournalEntries(): HasMany { return $this->hasMany(\App\Models\Accounting\AccJournalEntry::class, 'posted_by'); }
    public function accExpenses(): HasMany { return $this->hasMany(\App\Models\Accounting\AccExpense::class, 'requested_by'); }
    public function accExpensesRecords(): HasMany { return $this->hasMany(\App\Models\Accounting\AccExpense::class, 'approved_by'); }
    public function accCashboxes(): HasMany { return $this->hasMany(\App\Models\Accounting\AccCashboxe::class, 'custodian_user_id'); }
    public function accCashMovements(): HasMany { return $this->hasMany(\App\Models\Accounting\AccCashMovement::class, 'initiated_by'); }
    public function accCashMovementsRecords(): HasMany { return $this->hasMany(\App\Models\Accounting\AccCashMovement::class, 'approved_by'); }
    public function accBankReconciliations(): HasMany { return $this->hasMany(\App\Models\Accounting\AccBankReconciliation::class, 'prepared_by'); }
    public function accBankReconciliationsRecords(): HasMany { return $this->hasMany(\App\Models\Accounting\AccBankReconciliation::class, 'approved_by'); }
    public function payRefunds(): HasMany { return $this->hasMany(\App\Models\Payments\PayRefund::class, 'requested_by'); }
    public function payRefundsRecords(): HasMany { return $this->hasMany(\App\Models\Payments\PayRefund::class, 'approved_by'); }
    public function payReconciliations(): HasMany { return $this->hasMany(\App\Models\Payments\PayReconciliation::class, 'prepared_by'); }
    public function payReconciliationsRecords(): HasMany { return $this->hasMany(\App\Models\Payments\PayReconciliation::class, 'approved_by'); }
    public function notifMessages(): HasMany { return $this->hasMany(\App\Models\Operations\NotifMessage::class, 'user_id'); }
    public function auditLogs(): HasMany { return $this->hasMany(\App\Models\Operations\AuditLog::class, 'actor_user_id'); }
    public function auditSecurityEvents(): HasMany { return $this->hasMany(\App\Models\Operations\AuditSecurityEvent::class, 'user_id'); }
    public function docFiles(): HasMany { return $this->hasMany(\App\Models\Operations\DocFile::class, 'uploaded_by'); }
    public function reportExports(): HasMany { return $this->hasMany(\App\Models\Operations\ReportExport::class, 'requested_by'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function isPlatformAdmin(): bool { return (bool) $this->is_platform_admin; }
}
