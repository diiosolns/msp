<?php
namespace App\Services\Tenants;

use App\Models\Tenancy\SubSubscription;
use App\Models\Tenancy\SubInvoice;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class TenantSubscriptionService
{
    public function __construct(private readonly TenantManagementAccess $access) {}

    public function listing(): LengthAwarePaginator
    {
        return SubSubscription::query()->with('plan')->where('tenant_id', $this->access->id())
            ->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function find(int $id): SubSubscription
    {
        return SubSubscription::query()->with('plan')->where('tenant_id', $this->access->id())
            ->whereKey($id)->firstOrFail();
    }

    public function invoices(int $subscriptionId): LengthAwarePaginator
    {
        return SubInvoice::query()->where('tenant_id', $this->access->id())
            ->where('subscription_id', $subscriptionId)->orderByDesc('id')->paginate(15)->withQueryString();
    }
}
