<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function __construct(private readonly PlatformBillingService $billing) {}

    private function id(string|int $invoice): int
    {
        abort_unless(ctype_digit((string) $invoice) && (int) $invoice > 0, 404);
        return (int) $invoice;
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        return view('platform.invoices.index', [
            'invoices' => $this->billing->invoices($filters),
            'tenants' => $this->billing->tenants(),
            'filters' => $filters,
            'overdueOnly' => false,
        ]);
    }

    public function overdue(Request $request): View
    {
        $filters = $this->filters($request);
        return view('platform.invoices.index', [
            'invoices' => $this->billing->invoices($filters, true),
            'tenants' => $this->billing->tenants(),
            'filters' => $filters,
            'overdueOnly' => true,
        ]);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([...PlatformBillingService::INVOICE_STATUSES, 'overdue'])],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    public function create(Request $request): View
    {
        $request->validate(['subscription_id' => ['nullable', 'integer', 'min:1']]);
        return view('platform.invoices.create', [
            'subscriptions' => $this->billing->subscriptions(),
            'selectedSubscription' => $request->integer('subscription_id') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subscription_id' => ['required', 'integer', Rule::exists('sub_subscriptions', 'id')],
            'invoice_number' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\/-]+$/'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d'],
            'subtotal' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'tax' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', \App\Support\FormOptions::currencyRule()],
            'issued_at' => ['required', 'date'],
            'due_at' => ['nullable', 'date'],
        ]);
        $id = $this->billing->issue($data, $request->user()?->id);
        return redirect()->route('platform.invoices.show', $id)->with('success', 'Invoice issued. No payment has been collected.');
    }

    public function show(string|int $invoice): View
    {
        $id = $this->id($invoice);
        return view('platform.invoices.show', [
            'invoice' => $this->billing->invoice($id),
            'payments' => $this->billing->invoicePayments($id),
        ]);
    }

    public function void(Request $request, string|int $invoice): RedirectResponse
    {
        $this->billing->void($this->id($invoice), $request->user()?->id);
        return back()->with('success', 'Invoice voided.');
    }
}
