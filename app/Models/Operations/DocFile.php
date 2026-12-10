<?php

namespace App\Models\Operations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class DocFile extends Model
{
    use BelongsToTenant;
    protected $table = 'doc_files';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'uploaded_at' => 'immutable_datetime',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function uploadedBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'uploaded_by'); }
}
