<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ClientGroup extends Model
{
    use BelongsToTenant;
    protected $table = 'client_groups';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'formed_at' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function clientGroupMembers(): HasMany { return $this->hasMany(\App\Models\Clients\ClientGroupMember::class, 'group_id'); }
    public function loanApplications(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplication::class, 'group_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
