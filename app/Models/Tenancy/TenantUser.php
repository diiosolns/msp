<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class TenantUser extends Model
{
    use BelongsToTenant;
    protected $table = 'tenant_users';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'joined_at' => 'immutable_date',
        'left_at' => 'immutable_date',
        'is_owner' => 'boolean',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function user(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'user_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
