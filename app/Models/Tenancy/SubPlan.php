<?php

namespace App\Models\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class SubPlan extends Model
{
    protected $table = 'sub_plans';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'price' => 'decimal:4',
        'max_branches' => 'integer',
        'max_users' => 'integer',
        'max_clients' => 'integer',
        'features' => 'array',
        'is_active' => 'boolean',
    ]; }

    public function subSubscriptions(): HasMany { return $this->hasMany(\App\Models\Tenancy\SubSubscription::class, 'plan_id'); }
}
