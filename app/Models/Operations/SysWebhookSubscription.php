<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SysWebhookSubscription extends Model
{
    use BelongsToTenant;
    protected $table = 'sys_webhook_subscriptions';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'active' => 'boolean',
        'retry_policy' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function sysWebhookDeliveries(): HasMany { return $this->hasMany(\App\Models\Operations\SysWebhookDelivery::class, 'subscription_id'); }
}
