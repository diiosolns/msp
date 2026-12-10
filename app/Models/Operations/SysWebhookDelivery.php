<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SysWebhookDelivery extends Model
{
    use BelongsToTenant;
    protected $table = 'sys_webhook_deliveries';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'payload' => 'array',
        'attempts' => 'integer',
        'last_response_code' => 'integer',
        'next_attempt_at' => 'immutable_datetime',
        'delivered_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function subscription(): BelongsTo { return $this->belongsTo(\App\Models\Operations\SysWebhookSubscription::class, 'subscription_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
