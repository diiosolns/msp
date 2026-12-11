<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanApplicationGuarantor extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_application_guarantors';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'guaranteed_amount' => 'decimal:4',
        'accepted_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function application(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanApplication::class, 'application_id'); }
    public function guarantor(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientGuarantor::class, 'guarantor_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
