<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanReschedule extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_reschedules';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'old_maturity_date' => 'immutable_date',
        'new_maturity_date' => 'immutable_date',
        'old_terms' => 'array',
        'new_terms' => 'array',
        'approved_at' => 'immutable_datetime',
        'effective_at' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loan(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanAccount::class, 'loan_id'); }
    public function requestedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'requested_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approved_by'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
