<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanApplicationCollateral extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_application_collaterals';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'pledged_value' => 'decimal:2',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function application(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanApplication::class, 'application_id'); }
    public function collateral(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientCollateral::class, 'collateral_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
