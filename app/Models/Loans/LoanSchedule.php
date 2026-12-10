<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanSchedule extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_schedules';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'installment_number' => 'integer',
        'due_date' => 'immutable_date',
        'opening_principal' => 'decimal:2',
        'principal_due' => 'decimal:2',
        'interest_due' => 'decimal:2',
        'fees_due' => 'decimal:2',
        'penalty_due' => 'decimal:2',
        'principal_paid' => 'decimal:2',
        'interest_paid' => 'decimal:2',
        'fees_paid' => 'decimal:2',
        'penalty_paid' => 'decimal:2',
        'paid_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loan(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanAccount::class, 'loan_id'); }
    public function loanRepaymentAllocations(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRepaymentAllocation::class, 'schedule_id'); }
    public function loanPenalties(): HasMany { return $this->hasMany(\App\Models\Loans\LoanPenalty::class, 'schedule_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeDueBefore(Builder $query, string $date): Builder { return $query->whereDate('due_date', '<=', $date); }
}
