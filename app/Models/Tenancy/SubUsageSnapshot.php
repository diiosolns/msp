<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class SubUsageSnapshot extends Model
{
    use BelongsToTenant;
    protected $table = 'sub_usage_snapshots';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'period_start' => 'immutable_date',
        'period_end' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
}
