<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanApproval extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_approvals';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'approval_level' => 'integer',
        'approved_amount' => 'decimal:4',
        'decided_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function application(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanApplication::class, 'application_id'); }
    public function approverUser(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'approver_user_id'); }
}
