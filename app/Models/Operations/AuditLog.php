<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AuditLog extends Model
{
    use BelongsToTenant;
    protected $table = 'audit_logs';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'before_values' => 'array',
        'after_values' => 'array',
        'occurred_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function actorUser(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'actor_user_id'); }
}
