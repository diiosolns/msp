<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;

final class ChartOfAccountController extends AccountingCrudController
{
    protected string $module = 'chart-of-accounts';
}
