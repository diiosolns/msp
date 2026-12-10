<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ClientDocument extends Model
{
    use BelongsToTenant;
    protected $table = 'client_documents';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'issued_at' => 'immutable_date',
        'expires_at' => 'immutable_date',
        'verified_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
    public function verifiedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'verified_by'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
