<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanAppraisal extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_appraisals';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'income' => 'decimal:2',
        'expenses' => 'decimal:2',
        'existing_debt' => 'decimal:2',
        'debt_service_ratio' => 'decimal:2',
        'recommended_amount' => 'decimal:2',
        'appraised_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function application(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanApplication::class, 'application_id'); }
    public function officer(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'officer_id'); }
}
