<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccFiscalYear extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_fiscal_years';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'start_date' => 'immutable_date',
        'end_date' => 'immutable_date',
        'closed_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function closedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'closed_by'); }
    public function accFiscalPeriods(): HasMany { return $this->hasMany(\App\Models\Accounting\AccFiscalPeriod::class, 'fiscal_year_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
