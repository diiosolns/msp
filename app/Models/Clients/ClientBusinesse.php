<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ClientBusinesse extends Model
{
    use BelongsToTenant;
    protected $table = 'client_businesses';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'estimated_monthly_revenue' => 'decimal:4',
        'established_at' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
}
