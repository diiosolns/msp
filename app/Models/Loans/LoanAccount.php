<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanAccount extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_accounts';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'principal_amount' => 'decimal:2',
        'annual_interest_rate' => 'decimal:2',
        'term' => 'integer',
        'disbursed_at' => 'immutable_date',
        'first_due_date' => 'immutable_date',
        'maturity_date' => 'immutable_date',
        'principal_outstanding' => 'decimal:2',
        'interest_outstanding' => 'decimal:2',
        'fees_outstanding' => 'decimal:2',
        'penalty_outstanding' => 'decimal:2',
        'total_paid' => 'decimal:2',
        'days_past_due' => 'integer',
        'closed_at' => 'immutable_datetime',
        'written_off_at' => 'immutable_datetime',
        'version' => 'integer',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function application(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanApplication::class, 'application_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function loanProduct(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanProduct::class, 'loan_product_id'); }
    public function loanSchedules(): HasMany { return $this->hasMany(\App\Models\Loans\LoanSchedule::class, 'loan_id'); }
    public function loanDisbursements(): HasMany { return $this->hasMany(\App\Models\Loans\LoanDisbursement::class, 'loan_id'); }
    public function loanRepayments(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRepayment::class, 'loan_id'); }
    public function loanPenalties(): HasMany { return $this->hasMany(\App\Models\Loans\LoanPenalty::class, 'loan_id'); }
    public function loanReschedules(): HasMany { return $this->hasMany(\App\Models\Loans\LoanReschedule::class, 'loan_id'); }
    public function loanCollectionCases(): HasMany { return $this->hasMany(\App\Models\Loans\LoanCollectionCase::class, 'loan_id'); }
    public function loanWriteOffs(): HasMany { return $this->hasMany(\App\Models\Loans\LoanWriteOff::class, 'loan_id'); }
    public function loanRecoveries(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRecovery::class, 'loan_id'); }
    public function accJournalLines(): HasMany { return $this->hasMany(\App\Models\Accounting\AccJournalLine::class, 'loan_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
