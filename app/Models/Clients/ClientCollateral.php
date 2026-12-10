<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ClientCollateral extends Model
{
    use BelongsToTenant;
    protected $table = 'client_collaterals';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'estimated_value' => 'decimal:2',
        'valuation_date' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function loanApplicationCollaterals(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplicationCollateral::class, 'collateral_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
