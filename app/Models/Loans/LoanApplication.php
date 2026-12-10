<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanApplication extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_applications';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'requested_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'term' => 'integer',
        'interest_rate' => 'decimal:2',
        'submitted_at' => 'immutable_datetime',
        'risk_score' => 'decimal:2',
        'metadata' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function group(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientGroup::class, 'group_id'); }
    public function loanProduct(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanProduct::class, 'loan_product_id'); }
    public function assignedOfficer(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'assigned_officer_id'); }
    public function loanApplicationDocuments(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplicationDocument::class, 'application_id'); }
    public function loanAppraisals(): HasMany { return $this->hasMany(\App\Models\Loans\LoanAppraisal::class, 'application_id'); }
    public function loanApprovals(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApproval::class, 'application_id'); }
    public function loanApplicationGuarantors(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplicationGuarantor::class, 'application_id'); }
    public function loanApplicationCollaterals(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplicationCollateral::class, 'application_id'); }
    public function loanAccounts(): HasMany { return $this->hasMany(\App\Models\Loans\LoanAccount::class, 'application_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
