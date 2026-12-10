<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class TenantSetting extends Model
{
    use BelongsToTenant;
    protected $table = 'tenant_settings';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'setting_value' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function updatedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'updated_by'); }
}
