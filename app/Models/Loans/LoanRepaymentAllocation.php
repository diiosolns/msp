<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanRepaymentAllocation extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_repayment_allocations';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:2',
        'allocation_order' => 'integer',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function repayment(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanRepayment::class, 'repayment_id'); }
    public function schedule(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanSchedule::class, 'schedule_id'); }
}
