<?php
namespace App\Models\Accounting;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class AccAccountBalance extends Model
{
    use BelongsToTenant;
    protected $table='acc_account_balances';
    protected $guarded=['*'];
    protected $casts=[
        'opening_debit'=>'decimal:4','opening_credit'=>'decimal:4','period_debit'=>'decimal:4',
        'period_credit'=>'decimal:4','closing_debit'=>'decimal:4','closing_credit'=>'decimal:4',
    ];
}
