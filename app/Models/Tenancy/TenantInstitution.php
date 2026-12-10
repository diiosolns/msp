<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class TenantInstitution extends Model
{
    protected $table = 'tenant_institutions';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'license_expiry' => 'immutable_date',
        'onboarded_at' => 'immutable_datetime',
        'suspended_at' => 'immutable_datetime',
        'metadata' => 'array',
    ]; }

    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
