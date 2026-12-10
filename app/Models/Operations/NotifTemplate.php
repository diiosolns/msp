<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class NotifTemplate extends Model
{
    use BelongsToTenant;
    protected $table = 'notif_templates';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'enabled' => 'boolean',
        'variables' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function notifMessages(): HasMany { return $this->hasMany(\App\Models\Operations\NotifMessage::class, 'template_id'); }
}
