<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AuditSecurityEvent extends Model
{
    use BelongsToTenant;
    protected $table = 'audit_security_events';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'details' => 'array',
        'occurred_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function user(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'user_id'); }
}
