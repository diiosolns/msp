<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class OpsDailySnapshot extends Model
{
    use BelongsToTenant;
    protected $table = 'ops_daily_snapshots';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'snapshot_date' => 'immutable_date',
        'active_clients' => 'integer',
        'active_loans' => 'integer',
        'gross_loan_portfolio' => 'decimal:4',
        'par_1' => 'decimal:4',
        'par_30' => 'decimal:4',
        'par_90' => 'decimal:4',
        'collections' => 'decimal:4',
        'savings_balance' => 'decimal:4',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
}
