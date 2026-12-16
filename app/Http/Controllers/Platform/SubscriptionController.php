<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformSubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(private readonly PlatformSubscriptionService $service) {}

    private function id(string|int $subscription): int
    {
        abort_unless(ctype_digit((string)$subscription) && (int)$subscription > 0, 404);
        return (int)$subscription;
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(PlatformSubscriptionService::STATUSES)],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'plan_id' => ['nullable', 'integer', 'min:1'],
        ]);
        return view('platform.subscriptions.index', [
            'subscriptions' => $this->service->browse($filters),
            'tenants' => $this->service->tenants(),
            'plans' => $this->service->plans(),
            'statuses' => PlatformSubscriptionService::STATUSES,
        ]);
    }

    public function create(): View
    {
        return view('platform.subscriptions.form', [
            'subscription' => null, 'tenants' => $this->service->tenants(),
            'plans' => $this->service->plans(), 'statuses' => PlatformSubscriptionService::STATUSES,
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'tenant_id' => ['required', 'integer', Rule::exists('tenant_institutions', 'id')],
            'plan_id' => ['required', 'integer', Rule::exists('sub_plans', 'id')],
            'status' => ['required', Rule::in(PlatformSubscriptionService::STATUSES)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date'],
            'trial_ends_at' => ['nullable', 'date'],
            'billing_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', \App\Support\FormOptions::currencyRule()],
            'agreed_price' => ['required', 'numeric', 'min:0', 'max:9999999999999999.9999', 'decimal:0,4'],
            'metadata' => ['nullable', 'json', 'max:20000'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->service->save($this->validated($request), null, $request->user()?->id);
        return redirect()->route('platform.subscriptions.show', $id)->with('success', 'Subscription created. No invoice or payment has been generated.');
    }

    public function show(string|int $subscription): View
    {
        $id = $this->id($subscription);
        return view('platform.subscriptions.show', [
            'subscription' => $this->service->find($id),
            'invoices' => $this->service->invoices($id),
            'payments' => $this->service->payments($id),
        ]);
    }

    public function edit(string|int $subscription): View
    {
        return view('platform.subscriptions.form', [
            'subscription' => $this->service->find($this->id($subscription)),
            'tenants' => $this->service->tenants(), 'plans' => $this->service->plans(),
            'statuses' => PlatformSubscriptionService::STATUSES,
        ]);
    }

    public function update(Request $request, string|int $subscription): RedirectResponse
    {
        $id = $this->id($subscription);
        $this->service->save($this->validated($request), $id, $request->user()?->id);
        return redirect()->route('platform.subscriptions.show', $id)->with('success', 'Subscription updated.');
    }

    public function destroy(Request $request, string|int $subscription): RedirectResponse
    {
        $this->service->delete($this->id($subscription), $request->user()?->id);
        return redirect()->route('platform.subscriptions.index')->with('success', 'Subscription deleted.');
    }

    public function renew(Request $request, string|int $subscription): RedirectResponse
    {
        $data = $request->validate(['ends_at' => ['required', 'date']]);
        $id = $this->id($subscription);
        $this->service->renew($id, $data['ends_at'], $request->user()?->id);
        return redirect()->route('platform.subscriptions.show', $id)->with('success', 'Subscription renewed. Billing is not generated automatically.');
    }

    public function cancel(Request $request, string|int $subscription): RedirectResponse
    {
        $id = $this->id($subscription);
        $this->service->cancel($id, $request->user()?->id);
        return redirect()->route('platform.subscriptions.show', $id)->with('success', 'Subscription cancelled. Existing invoices and payments were not changed.');
    }
}
