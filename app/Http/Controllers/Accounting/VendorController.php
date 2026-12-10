<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;

final class VendorController extends AccountingCrudController
{
    protected string $module = 'vendors';
}
