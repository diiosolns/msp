<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;

final class FiscalPeriodController extends AccountingCrudController
{
    protected string $module = 'periods';
}
