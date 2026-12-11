<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanPenalty extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_penalties';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'assessed_amount' => 'decimal:4',
        'waived_amount' => 'decimal:4',
        'paid_amount' => 'decimal:4',
        'assessed_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loan(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanAccount::class, 'loan_id'); }
    public function schedule(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanSchedule::class, 'schedule_id'); }
    public function waivedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'waived_by'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalEntry::class, 'journal_entry_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
