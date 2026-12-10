<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class TenantKycRequirement extends Model
{
    use BelongsToTenant;
    protected $table = 'tenant_kyc_requirements';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'is_required' => 'boolean',
        'validation_rules' => 'array',
        'expiry_required' => 'boolean',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
}
