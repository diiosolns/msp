<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanProduct extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_products';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'min_principal' => 'decimal:4',
        'max_principal' => 'decimal:4',
        'min_term' => 'integer',
        'max_term' => 'integer',
        'annual_interest_rate' => 'decimal:8',
        'grace_period_days' => 'integer',
        'penalty_rate' => 'decimal:8',
        'allow_early_repayment' => 'boolean',
        'allow_rescheduling' => 'boolean',
        'requires_guarantor' => 'boolean',
        'requires_collateral' => 'boolean',
        'gl_mapping' => 'array',
        'effective_from' => 'immutable_date',
        'effective_to' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loanProductFees(): HasMany { return $this->hasMany(\App\Models\Loans\LoanProductFee::class, 'loan_product_id'); }
    public function loanApplications(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplication::class, 'loan_product_id'); }
    public function loanAccounts(): HasMany { return $this->hasMany(\App\Models\Loans\LoanAccount::class, 'loan_product_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
