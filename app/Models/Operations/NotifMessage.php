<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class NotifMessage extends Model
{
    use BelongsToTenant;
    protected $table = 'notif_messages';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'scheduled_at' => 'immutable_datetime',
        'sent_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function user(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'user_id'); }
    public function template(): BelongsTo { return $this->belongsTo(\App\Models\Operations\NotifTemplate::class, 'template_id'); }
    public function notifDeliveryLogs(): HasMany { return $this->hasMany(\App\Models\Operations\NotifDeliveryLog::class, 'message_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
