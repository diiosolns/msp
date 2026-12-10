<?php

namespace App\Services\Platform;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use stdClass;

/** All monetary writes require InnoDB tables and unique DB indexes; see README. */
class PlatformBillingService
{
    public const INVOICE_STATUSES = ['issued', 'partial', 'paid', 'void'];
    public const PAYMENT_STATUSES = ['completed', 'reversed'];

    private function invoiceQuery()
    {
        return DB::table('sub_invoices as i')
            ->join('tenant_institutions as t', 't.id', '=', 'i.tenant_id')
            ->join('sub_subscriptions as s', 's.id', '=', 'i.subscription_id')
            ->join('sub_plans as p', 'p.id', '=', 's.plan_id')
            ->select('i.*', 't.legal_name as tenant_name', 't.code as tenant_code',
                'p.name as plan_name', 's.status as subscription_status');
    }

    private function paymentQuery()
    {
        return DB::table('sub_payments as pay')
            ->join('sub_invoices as i', 'i.id', '=', 'pay.invoice_id')
            ->join('tenant_institutions as t', 't.id', '=', 'pay.tenant_id')
            ->select('pay.*', 'i.invoice_number', 'i.total as invoice_total',
                'i.amount_paid as invoice_paid', 't.legal_name as tenant_name');
    }

    public function invoice(int $id): stdClass
    {
        return $this->invoiceQuery()->where('i.id', $id)->first() ?? abort(404);
    }

    public function payment(int $id): stdClass
    {
        return $this->paymentQuery()->where('pay.id', $id)->first() ?? abort(404);
    }

    public function invoices(array $filters = [], bool $overdueOnly = false): LengthAwarePaginator
    {
        $q = $this->invoiceQuery();
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $q->where(fn ($query) => $query->where('i.invoice_number', 'like', "%{$search}%")
                ->orWhere('t.legal_name', 'like', "%{$search}%")
                ->orWhere('t.code', 'like', "%{$search}%"));
        }
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'overdue') $overdueOnly = true;
            else $q->where('i.status', $filters['status']);
        }
        if (!empty($filters['tenant_id'])) $q->where('i.tenant_id', $filters['tenant_id']);
        if ($overdueOnly) {
            $q->whereNotNull('i.due_at')->where('i.due_at', '<', now())
                ->whereColumn('i.amount_paid', '<', 'i.total')->where('i.status', '<>', 'void');
        }
        return $q->orderByDesc('i.issued_at')->orderByDesc('i.id')->paginate(15)->withQueryString();
    }

    public function payments(array $filters = []): LengthAwarePaginator
    {
        $q = $this->paymentQuery();
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $q->where(fn ($query) => $query->where('i.invoice_number', 'like', "%{$search}%")
                ->orWhere('pay.provider_reference', 'like', "%{$search}%")
                ->orWhere('t.legal_name', 'like', "%{$search}%"));
        }
        if (!empty($filters['status'])) $q->where('pay.status', $filters['status']);
        if (!empty($filters['tenant_id'])) $q->where('pay.tenant_id', $filters['tenant_id']);
        return $q->orderByDesc('pay.id')->paginate(15)->withQueryString();
    }

    public function subscriptions(): \Illuminate\Support\Collection
    {
        return DB::table('sub_subscriptions as s')
            ->join('tenant_institutions as t', 't.id', '=', 's.tenant_id')
            ->join('sub_plans as p', 'p.id', '=', 's.plan_id')
            ->select('s.id', 's.tenant_id', 's.billing_currency', 's.agreed_price',
                't.legal_name as tenant_name', 'p.name as plan_name')
            ->orderByDesc('s.id')->get();
    }

    public function tenants(): \Illuminate\Support\Collection
    {
        return DB::table('tenant_institutions')->select('id', 'legal_name')->orderBy('legal_name')->get();
    }

    public function invoicePayments(int $invoiceId): \Illuminate\Support\Collection
    {
        return DB::table('sub_payments')->where('invoice_id', $invoiceId)->orderByDesc('id')->get();
    }

    public function issue(array $data, ?int $actorId): int
    {
        return DB::transaction(function () use ($data, $actorId) {
            $subscription = DB::table('sub_subscriptions')->where('id', $data['subscription_id'])
                ->lockForUpdate()->first();
            if (!$subscription) throw ValidationException::withMessages(['subscription_id' => 'Select an existing subscription.']);
            if (in_array($subscription->status, ['cancelled'], true)) {
                throw ValidationException::withMessages(['subscription_id' => 'Cannot issue a new invoice for a cancelled subscription.']);
            }
            $currency = strtoupper($data['currency_code']);
            if ($currency !== strtoupper($subscription->billing_currency)) {
                throw ValidationException::withMessages(['currency_code' => 'Currency must match the subscription billing currency.']);
            }
            $subtotal = BillingMoney::normalize((string) $data['subtotal']);
            $tax = BillingMoney::normalize((string) $data['tax']);
            $total = BillingMoney::add($subtotal, $tax);
            if (BillingMoney::compare($total, '0') <= 0) {
                throw ValidationException::withMessages(['subtotal' => 'Invoice total must be greater than zero.']);
            }
            if (strlen(explode('.', $total)[0]) > 16) {
                throw ValidationException::withMessages(['subtotal' => 'Invoice total exceeds the database precision.']);
            }
            $number = strtoupper(trim($data['invoice_number']));
            if (DB::table('sub_invoices')->where('invoice_number', $number)->exists()) {
                throw ValidationException::withMessages(['invoice_number' => 'This invoice number is already in use.']);
            }
            $start = Carbon::parse($data['period_start']);
            $end = Carbon::parse($data['period_end']);
            if ($end->lt($start)) {
                throw ValidationException::withMessages(['period_end' => 'Billing period end must not precede the start.']);
            }
            $issued = Carbon::parse($data['issued_at']);
            $due = !empty($data['due_at']) ? Carbon::parse($data['due_at']) : null;
            if ($due && $due->lt($issued)) {
                throw ValidationException::withMessages(['due_at' => 'Due date cannot precede issue date.']);
            }
            $overlap = DB::table('sub_invoices')->where('subscription_id', $subscription->id)
                ->where('status', '<>', 'void')
                ->where('period_start', '<=', $end->toDateString())
                ->where('period_end', '>=', $start->toDateString())->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['period_start' => 'An existing non-void invoice covers part of this billing period.']);
            }
            $id = DB::table('sub_invoices')->insertGetId([
                'tenant_id' => $subscription->tenant_id,
                'subscription_id' => $subscription->id,
                'invoice_number' => $number,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total' => $total,
                'amount_paid' => '0.0000',
                'currency_code' => $currency,
                'status' => 'issued',
                'issued_at' => $issued->toDateTimeString(),
                'due_at' => $due?->toDateTimeString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Log::notice('Platform invoice issued', ['invoice_id' => $id, 'actor_id' => $actorId]);
            return $id;
        }, 3);
    }

    public function void(int $invoiceId, ?int $actorId): void
    {
        DB::transaction(function () use ($invoiceId, $actorId) {
            $invoice = DB::table('sub_invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            if (!$invoice) abort(404);
            if ($invoice->status === 'void') throw ValidationException::withMessages(['status' => 'Invoice is already void.']);
            if (BillingMoney::compare((string) $invoice->amount_paid, '0') !== 0 ||
                DB::table('sub_payments')->where('invoice_id', $invoiceId)->where('status', 'completed')->exists()) {
                throw ValidationException::withMessages(['status' => 'Cannot void an invoice with completed payments. Reverse the payments first.']);
            }
            DB::table('sub_invoices')->where('id', $invoiceId)->update(['status' => 'void', 'updated_at' => now()]);
            Log::warning('Platform invoice voided', ['invoice_id' => $invoiceId, 'actor_id' => $actorId]);
        }, 3);
    }

    public function recordPayment(array $data, ?int $actorId): int
    {
        return DB::transaction(function () use ($data, $actorId) {
            $invoice = DB::table('sub_invoices')->where('id', $data['invoice_id'])->lockForUpdate()->first();
            if (!$invoice) throw ValidationException::withMessages(['invoice_id' => 'Invoice not found.']);
            if ($invoice->status === 'void') throw ValidationException::withMessages(['invoice_id' => 'Cannot pay a void invoice.']);
            $currency = strtoupper($data['currency_code']);
            if ($currency !== strtoupper($invoice->currency_code)) {
                throw ValidationException::withMessages(['currency_code' => 'Payment currency must match the invoice.']);
            }
            $amount = BillingMoney::normalize((string) $data['amount']);
            if (BillingMoney::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }
            $remaining = BillingMoney::subtract((string) $invoice->total, (string) $invoice->amount_paid);
            if (BillingMoney::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds outstanding balance of ' . $remaining . '.']);
            }
            $provider = trim((string) ($data['provider'] ?? ''));
            $reference = trim((string) ($data['provider_reference'] ?? ''));
            if ($reference !== '' && DB::table('sub_payments')->where('provider', $provider ?: null)
                ->where('provider_reference', $reference)->where('status', 'completed')->exists()) {
                throw ValidationException::withMessages(['provider_reference' => 'A completed payment already uses this provider reference.']);
            }
            $paidAt = Carbon::parse($data['paid_at']);
            if ($paidAt->gt(now()->addMinutes(5))) {
                throw ValidationException::withMessages(['paid_at' => 'Payment confirmation time cannot be in the future.']);
            }
            $id = DB::table('sub_payments')->insertGetId([
                'tenant_id' => $invoice->tenant_id,
                'invoice_id' => $invoice->id,
                'amount' => $amount,
                'currency_code' => $currency,
                'provider' => $provider ?: null,
                'provider_reference' => $reference ?: null,
                'payment_method' => $data['payment_method'],
                'paid_at' => $paidAt->toDateTimeString(),
                'status' => 'completed',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->syncInvoice($invoice->id);
            Log::notice('Platform confirmed payment recorded', ['payment_id' => $id, 'invoice_id' => $invoice->id, 'actor_id' => $actorId]);
            return $id;
        }, 3);
    }

    public function reversePayment(int $paymentId, string $reason, ?int $actorId): void
    {
        DB::transaction(function () use ($paymentId, $reason, $actorId) {
            $lookup = DB::table('sub_payments')->where('id', $paymentId)->first();
            if (!$lookup) abort(404);
            // Lock invoice first: same lock order as recordPayment, prevents concurrent overpayment.
            DB::table('sub_invoices')->where('id', $lookup->invoice_id)->lockForUpdate()->first() ?? abort(404);
            $payment = DB::table('sub_payments')->where('id', $paymentId)->lockForUpdate()->first();
            if (!$payment || $payment->status !== 'completed') {
                throw ValidationException::withMessages(['status' => 'Only completed payments can be reversed.']);
            }
            DB::table('sub_payments')->where('id', $paymentId)->update(['status' => 'reversed', 'updated_at' => now()]);
            $this->syncInvoice((int) $payment->invoice_id);
            Log::warning('Platform payment reversed', ['payment_id' => $paymentId, 'actor_id' => $actorId, 'reason' => $reason]);
        }, 3);
    }

    /** Call only inside a transaction holding the corresponding invoice lock. */
    private function syncInvoice(int $invoiceId): void
    {
        $invoice = DB::table('sub_invoices')->where('id', $invoiceId)->first();
        $payments = DB::table('sub_payments')->where('invoice_id', $invoiceId)
            ->where('status', 'completed')->pluck('amount');
        $paid = '0.0000';
        foreach ($payments as $amount) $paid = BillingMoney::add($paid, (string) $amount);
        if (BillingMoney::compare($paid, (string) $invoice->total) > 0) {
            throw ValidationException::withMessages(['amount' => 'Completed payments exceed invoice total.']);
        }
        $status = $invoice->status === 'void' ? 'void' :
            (BillingMoney::compare($paid, (string) $invoice->total) === 0 ? 'paid' :
                (BillingMoney::compare($paid, '0') > 0 ? 'partial' : 'issued'));
        DB::table('sub_invoices')->where('id', $invoiceId)->update([
            'amount_paid' => $paid, 'status' => $status, 'updated_at' => now(),
        ]);
    }

    public function dashboard(): array
    {
        $base = DB::table('sub_invoices')->where('status', '<>', 'void');
        $totals = (clone $base)->selectRaw('COUNT(*) as invoice_count')->first();
        $unpaid = (clone $base)->whereColumn('amount_paid', '<', 'total')->count();
        $overdue = (clone $base)->whereNotNull('due_at')->where('due_at', '<', now())
            ->whereColumn('amount_paid', '<', 'total')->count();
        $paid = (clone $base)->where('status', 'paid')->count();
        $byCurrency = (clone $base)->select('currency_code')
            ->selectRaw('SUM(total) as billed, SUM(amount_paid) as collected, SUM(total - amount_paid) as outstanding')
            ->groupBy('currency_code')->orderBy('currency_code')->get();
        return compact('totals', 'unpaid', 'overdue', 'paid', 'byCurrency');
    }
}
