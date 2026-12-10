<?php

namespace App\Models\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class PayWebhookEvent extends Model
{
    use BelongsToTenant;
    protected $table = 'pay_webhook_events';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'signature_valid' => 'boolean',
        'payload' => 'array',
        'received_at' => 'immutable_datetime',
        'processed_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function integration(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantIntegration::class, 'integration_id'); }
}
