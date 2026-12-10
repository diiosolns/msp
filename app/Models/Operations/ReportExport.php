<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ReportExport extends Model
{
    use BelongsToTenant;
    protected $table = 'report_exports';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'filters' => 'array',
        'expires_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function requestedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'requested_by'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
