<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccBankStatementLine extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_bank_statement_lines';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'transaction_date' => 'immutable_date',
        'debit' => 'decimal:4',
        'credit' => 'decimal:4',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function reconciliation(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccBankReconciliation::class, 'reconciliation_id'); }
    public function matchedJournalLine(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccJournalLine::class, 'matched_journal_line_id'); }
}
