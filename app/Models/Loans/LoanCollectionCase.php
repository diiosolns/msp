<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanCollectionCase extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_collection_cases';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'opened_at' => 'immutable_datetime',
        'next_action_at' => 'immutable_datetime',
        'closed_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function loan(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanAccount::class, 'loan_id'); }
    public function assignedTo(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'assigned_to'); }
    public function loanCollectionActions(): HasMany { return $this->hasMany(\App\Models\Loans\LoanCollectionAction::class, 'case_id'); }
}
