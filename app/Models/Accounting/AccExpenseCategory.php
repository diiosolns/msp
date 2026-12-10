<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\BelongsToTenant;

class AccExpenseCategory extends Model
{
    use BelongsToTenant;
    protected $table = 'acc_expense_categories';
    protected $guarded = ['id'];

    public function tenant(): BelongsTo { return $this->belongsTo(\App\Models\Tenancy\TenantInstitution::class, 'tenant_id'); }
    public function glAccount(): BelongsTo { return $this->belongsTo(\App\Models\Accounting\ChartOfAccount::class, 'gl_account_id'); }
    public function accExpenses(): HasMany { return $this->hasMany(\App\Models\Accounting\AccExpense::class, 'category_id'); }
    public function scopeWithStatus(Builder $query, string $status): Builder { return $query->where('status', $status); }
}
