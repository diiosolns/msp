<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanRecovery extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_recoveries';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:4',
        'recovered_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loan(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanAccount::class, 'loan_id'); }
    public function writeOff(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanWriteOff::class, 'write_off_id'); }
    public function paymentTransaction(): BelongsTo { return $this->belongsTo(\App\Models\Payments\PayTransaction::class, 'payment_transaction_id'); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalEntry::class, 'journal_entry_id'); }
}
