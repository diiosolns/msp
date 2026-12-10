<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanCollectionAction extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_collection_actions';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'promise_to_pay_amount' => 'decimal:2',
        'promise_to_pay_date' => 'immutable_date',
        'performed_at' => 'immutable_datetime',
        'next_follow_up_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function case(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanCollectionCase::class, 'case_id'); }
    public function performedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'performed_by'); }
}
