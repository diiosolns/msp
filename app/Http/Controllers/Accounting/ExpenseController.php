<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;

final class ExpenseController extends AccountingCrudController
{
    protected string $module = 'expenses';
}
