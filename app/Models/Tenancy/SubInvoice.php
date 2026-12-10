<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SubInvoice extends Model
{
    use BelongsToTenant;
    protected $table = 'sub_invoices';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'period_start' => 'immutable_date',
        'period_end' => 'immutable_date',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'issued_at' => 'immutable_datetime',
        'due_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function subscription(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\SubSubscription::class, 'subscription_id'); }
    public function subPayments(): HasMany { return $this->hasMany(\App\Models\Tenancy\SubPayment::class, 'invoice_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
