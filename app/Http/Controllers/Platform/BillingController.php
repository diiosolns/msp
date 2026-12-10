<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformBillingService;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(private readonly PlatformBillingService $billing) {}

    public function index(): View
    {
        return view('platform.billing.index', [
            'summary' => $this->billing->dashboard(),
            'recentInvoices' => $this->billing->invoices([]),
            'recentPayments' => $this->billing->payments([]),
        ]);
    }
}
