<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanProductFee extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_product_fees';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:2',
        'percentage' => 'decimal:2',
        'is_refundable' => 'boolean',
        'active' => 'boolean',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loanProduct(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanProduct::class, 'loan_product_id'); }
    public function glAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'gl_account_id'); }
}
