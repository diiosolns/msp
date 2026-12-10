<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class NotifDeliveryLog extends Model
{
    use BelongsToTenant;
    protected $table = 'notif_delivery_logs';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'attempt_number' => 'integer',
        'response_payload' => 'array',
        'delivered_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function message(): BelongsTo { return $this->belongsTo(\App\Models\Operations\NotifMessage::class, 'message_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
