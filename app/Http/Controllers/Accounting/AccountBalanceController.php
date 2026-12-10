<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;

final class AccountBalanceController extends AccountingCrudController
{
    protected string $module = 'balances';
}
