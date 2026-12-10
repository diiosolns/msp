<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class TenantIntegration extends Model
{
    use BelongsToTenant;
    protected $table = 'tenant_integrations';
    protected $hidden = ['encrypted_credentials'];
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'configuration' => 'array',
        'last_synced_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function payWebhookEvents(): HasMany { return $this->hasMany(\App\Models\Payments\PayWebhookEvent::class, 'integration_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
