<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccBankReconciliation extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_bank_reconciliations';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'period_start' => 'immutable_date',
        'period_end' => 'immutable_date',
        'statement_opening' => 'decimal:4',
        'statement_closing' => 'decimal:4',
        'ledger_closing' => 'decimal:4',
        'difference' => 'decimal:4',
        'approved_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function bankAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\AccBankAccount::class, 'bank_account_id'); }
    public function preparedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'prepared_by'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approved_by'); }
    public function accBankStatementLines(): HasMany { return $this->hasMany(\App\Models\Accounting\AccBankStatementLine::class, 'reconciliation_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
