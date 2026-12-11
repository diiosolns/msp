<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanWriteOff extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_write_offs';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'principal_amount' => 'decimal:4',
        'interest_amount' => 'decimal:4',
        'fees_amount' => 'decimal:4',
        'penalty_amount' => 'decimal:4',
        'posted_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loan(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanAccount::class, 'loan_id'); }
    public function requestedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'requested_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approved_by'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalEntry::class, 'journal_entry_id'); }
    public function loanRecoveries(): HasMany { return $this->hasMany(\App\Models\Loans\LoanRecovery::class, 'write_off_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
