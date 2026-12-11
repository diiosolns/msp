<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class ClientKycReview extends Model
{
    use BelongsToTenant;
    protected $table = 'client_kyc_reviews';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'risk_score' => 'decimal:8',
        'reviewed_at' => 'immutable_datetime',
        'next_review_at' => 'immutable_date',
    ]; }

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function client(): BelongsTo { return $this->belongsTo(\App\Models\Clients\ClientProfile::class, 'client_id'); }
}
