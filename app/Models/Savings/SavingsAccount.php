<?php

namespace App\Models\Savings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SavingsAccount extends Model
{
    use BelongsToTenant;
    protected $table = 'savings_accounts';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'ledger_balance' => 'decimal:4',
        'available_balance' => 'decimal:4',
        'accrued_interest' => 'decimal:4',
        'opened_at' => 'immutable_datetime',
        'closed_at' => 'immutable_datetime',
        'approved_at' => 'immutable_datetime',
        'activated_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function savingsProduct(): BelongsTo { return $this->belongsTo(\App\Models\Savings\SavingsProduct::class, 'savings_product_id'); }
    public function savingsTransactions(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsTransaction::class, 'savings_account_id'); }
    public function savingsInterestAccruals(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsInterestAccrual::class, 'savings_account_id'); }
    public function savingsHolds(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsHold::class, 'savings_account_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
