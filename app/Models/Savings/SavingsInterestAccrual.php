<?php

namespace App\Models\Savings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SavingsInterestAccrual extends Model
{
    use BelongsToTenant;
    protected $table = 'savings_interest_accruals';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'accrual_date' => 'immutable_date',
        'opening_balance' => 'decimal:2',
        'interest_amount' => 'decimal:2',
        'annual_rate' => 'decimal:2',
        'posted' => 'boolean',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function savingsAccount(): BelongsTo { return $this->belongsTo(\App\Models\Savings\SavingsAccount::class, 'savings_account_id'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalEntry::class, 'journal_entry_id'); }
}
