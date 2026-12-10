<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SubPayment extends Model
{
    use BelongsToTenant;
    protected $table = 'sub_payments';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'amount' => 'decimal:2',
        'paid_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function invoice(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\SubInvoice::class, 'invoice_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
