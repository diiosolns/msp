<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccGlMapping extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_gl_mappings';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'configuration' => 'array',
        'active' => 'boolean',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function debitAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'debit_account_id'); }
    public function creditAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'credit_account_id'); }
}
