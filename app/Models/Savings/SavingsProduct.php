<?php

namespace App\Models\Savings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SavingsProduct extends Model
{
    use BelongsToTenant;
    protected $table = 'savings_products';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'min_opening_balance' => 'decimal:2',
        'min_balance' => 'decimal:2',
        'annual_interest_rate' => 'decimal:2',
        'withdrawal_limit' => 'integer',
        'withdrawal_fee' => 'decimal:2',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function savingsAccounts(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsAccount::class, 'savings_product_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
