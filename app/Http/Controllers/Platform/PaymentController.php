<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private readonly PlatformBillingService $billing) {}

    private function id(string|int $payment): int
    {
        abort_unless(ctype_digit((string) $payment) && (int) $payment > 0, 404);
        return (int) $payment;
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(PlatformBillingService::PAYMENT_STATUSES)],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
        ]);
        return view('platform.payments.index', [
            'payments' => $this->billing->payments($filters),
            'tenants' => $this->billing->tenants(),
        ]);
    }

    public function show(string|int $payment): View
    {
        return view('platform.payments.show', ['payment' => $this->billing->payment($this->id($payment))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'integer', Rule::exists('sub_invoices', 'id')],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'payment_method' => ['required', 'string', 'max:255'],
            'provider' => ['nullable', 'string', 'max:255'],
            'provider_reference' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['required', 'date'],
        ]);
        $id = $this->billing->recordPayment($data, $request->user()?->id);
        return redirect()->route('platform.payments.show', $id)->with('success', 'Confirmed payment recorded and invoice balance reconciled.');
    }

    public function reverse(Request $request, string|int $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $this->billing->reversePayment($this->id($payment), $data['reason'], $request->user()?->id);
        return redirect()->route('platform.payments.show', $payment)->with('success', 'Payment reversed and invoice balance recalculated.');
    }
}
