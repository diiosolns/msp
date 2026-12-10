<?php
namespace App\Http\Controllers\Tenants;

use App\Http\Controllers\Controller;
use App\Services\Tenants\TenantManagementAccess;
use App\Services\Tenants\TenantSubscriptionService;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(private readonly TenantManagementAccess $access,
        private readonly TenantSubscriptionService $service) {}

    public function index(): View
    {
        $this->access->view('subscription');
        $subscriptions = $this->service->listing();
        return view('tenants.subscription.index', compact('subscriptions'));
    }

    public function show(string|int $subscription): View
    {
        $this->access->view('subscription');
        $record = $this->service->find(TenantManagementAccess::routeId($subscription));
        $invoices = $this->service->invoices((int) $record->id);
        return view('tenants.subscription.show', compact('record', 'invoices'));
    }
}
