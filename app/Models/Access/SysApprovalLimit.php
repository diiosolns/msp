<?php
namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;

class SysApprovalLimit extends Model
{
    use BelongsToTenant;
    protected $table='sys_approval_limits';
    protected $guarded=['id'];
    protected function casts(): array { return ['maximum_amount'=>'decimal:4','active'=>'boolean']; }
    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class,'tenant_id'); }
    public function role(): BelongsTo { return $this->belongsTo(\App\Models\Access\SysRole::class,'role_id'); }
    public function user(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class,'user_id'); }
}
