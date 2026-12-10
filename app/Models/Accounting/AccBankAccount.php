<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccBankAccount extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_bank_accounts';
    protected $guarded = ['id'];

    // Never expose encrypted account numbers in views, JSON or logs.
    protected $hidden = ['account_number_encrypted', 'account_number_hash'];

    public function getMaskedAccountNumberAttribute(): string
    {
        try {
            $plain = \Illuminate\Support\Facades\Crypt::decryptString((string) $this->account_number_encrypted);
            $digits = preg_replace('/\s+/', '', $plain);
            return '•••• ' . substr($digits, -4);
        } catch (\Throwable $e) {
            return 'Account number protected';
        }
    }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function glAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'gl_account_id'); }
    public function accBankReconciliations(): HasMany { return $this->hasMany(\App\Models\Accounting\AccBankReconciliation::class, 'bank_account_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
