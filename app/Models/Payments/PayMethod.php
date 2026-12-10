<?php

namespace App\Models\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class PayMethod extends Model
{
    use BelongsToTenant;
    protected $table = 'pay_methods';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'enabled' => 'boolean',
        'configuration' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function payTransactions(): HasMany { return $this->hasMany(\App\Models\Payments\PayTransaction::class, 'method_id'); }
}
