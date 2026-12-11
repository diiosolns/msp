<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ClientGuarantor extends Model
{
    use BelongsToTenant;
    protected $table = 'client_guarantors';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'monthly_income' => 'decimal:4',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function loanApplicationGuarantors(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplicationGuarantor::class, 'guarantor_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
