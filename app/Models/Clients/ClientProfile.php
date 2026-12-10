<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ClientProfile extends Model
{
    use BelongsToTenant;
    protected $table = 'client_profiles';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'date_of_birth' => 'immutable_date',
        'monthly_income' => 'decimal:2',
        'registered_at' => 'immutable_datetime',
        'kyc_submitted_at' => 'immutable_datetime',
        'kyc_decided_at' => 'immutable_datetime',
        'kyc_version' => 'integer',
        'metadata' => 'array',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(\App\Models\Access\BranchOffice::class, 'branch_id'); }
    public function registeredBy(): BelongsTo { return $this->belongsTo(\App\Models\System\SysUser::class, 'registered_by'); }
    public function clientAddresses(): HasMany { return $this->hasMany(\App\Models\Clients\ClientAddresse::class, 'client_id'); }
    public function clientDocuments(): HasMany { return $this->hasMany(\App\Models\Clients\ClientDocument::class, 'client_id'); }
    public function clientContacts(): HasMany { return $this->hasMany(\App\Models\Clients\ClientContact::class, 'client_id'); }
    public function clientEmployment(): HasMany { return $this->hasMany(\App\Models\Clients\ClientEmployment::class, 'client_id'); }
    public function clientBusinesses(): HasMany { return $this->hasMany(\App\Models\Clients\ClientBusinesse::class, 'client_id'); }
    public function clientGroupMembers(): HasMany { return $this->hasMany(\App\Models\Clients\ClientGroupMember::class, 'client_id'); }
    public function clientGuarantors(): HasMany { return $this->hasMany(\App\Models\Clients\ClientGuarantor::class, 'client_id'); }
    public function clientCollaterals(): HasMany { return $this->hasMany(\App\Models\Clients\ClientCollateral::class, 'client_id'); }
    public function clientKycReviews(): HasMany { return $this->hasMany(\App\Models\Clients\ClientKycReview::class, 'client_id'); }
    public function loanApplications(): HasMany { return $this->hasMany(\App\Models\Loans\LoanApplication::class, 'client_id'); }
    public function loanAccounts(): HasMany { return $this->hasMany(\App\Models\Loans\LoanAccount::class, 'client_id'); }
    public function savingsAccounts(): HasMany { return $this->hasMany(\App\Models\Savings\SavingsAccount::class, 'client_id'); }
    public function accJournalLines(): HasMany { return $this->hasMany(\App\Models\Accounting\AccJournalLine::class, 'client_id'); }
    public function payTransactions(): HasMany { return $this->hasMany(\App\Models\Payments\PayTransaction::class, 'client_id'); }
    public function notifMessages(): HasMany { return $this->hasMany(\App\Models\Operations\NotifMessage::class, 'client_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
    public function scopeForBranch(Builder $query, int $branchId): Builder { return $query->where('branch_id', $branchId); }
}
