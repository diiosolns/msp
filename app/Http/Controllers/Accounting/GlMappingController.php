<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;

final class GlMappingController extends AccountingCrudController
{
    protected string $module = 'mappings';
}
