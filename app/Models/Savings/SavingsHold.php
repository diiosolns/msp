<?php

namespace App\Models\Savings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SavingsHold extends Model
{
    use BelongsToTenant;
    protected $table = 'savings_holds';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:4',
        'placed_at' => 'immutable_datetime',
        'released_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function savingsAccount(): BelongsTo { return $this->belongsTo(\App\Models\Savings\SavingsAccount::class, 'savings_account_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
