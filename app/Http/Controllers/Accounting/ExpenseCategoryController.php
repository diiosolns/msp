<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;

final class ExpenseCategoryController extends AccountingCrudController
{
    protected string $module = 'expense-categories';
}
