<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class TenantNumberSequence extends Model
{
    use BelongsToTenant;
    protected $table = 'tenant_number_sequences';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'year' => 'integer',
        'padding' => 'integer',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
}
