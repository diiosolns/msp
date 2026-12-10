<?php

namespace App\Models\Loans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class LoanApplicationDocument extends Model
{
    use BelongsToTenant;
    protected $table = 'loan_application_documents';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'verified_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function application(): BelongsTo { return $this->belongsTo(\App\Models\Loans\LoanApplication::class, 'application_id'); }
    public function uploadedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'uploaded_by'); }
    public function verifiedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'verified_by'); }
}
