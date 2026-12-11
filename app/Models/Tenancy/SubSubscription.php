<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SubSubscription extends Model
{
    use BelongsToTenant;
    protected $table = 'sub_subscriptions';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'starts_at' => 'immutable_datetime',
        'ends_at' => 'immutable_datetime',
        'trial_ends_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
        'agreed_price' => 'decimal:4',
        'metadata' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function plan(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\SubPlan::class, 'plan_id'); }
    public function subInvoices(): HasMany { return $this->hasMany(\App\Models\Tenancy\SubInvoice::class, 'subscription_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
