<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Accounting\ChartOfAccount;
use App\Models\Loans\LoanProduct;
use App\Models\Loans\LoanProductFee;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LoanProductController extends Controller
{
    // These are application choices; the supplied migrations store strings, not enums.
    private const STATUSES = ['draft', 'active', 'inactive'];
    private const TERM_UNITS = ['days', 'weeks', 'months', 'years'];
    private const INTEREST_METHODS = ['flat', 'reducing_balance'];
    private const FREQUENCIES = ['daily', 'weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'];
    private const PENALTY_METHODS = ['none', 'fixed', 'percentage'];
    private const FEE_METHODS = ['fixed', 'percentage'];
    private const FEE_EVENTS = ['application', 'approval', 'disbursement', 'repayment', 'closure'];

    public function __construct(private readonly TenantAccess $access) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.products.view');
        $query = LoanProduct::query()
            ->where('tenant_id', $this->access->id())
            ->withCount('loanProductFees');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(fn ($q) => $q->where('code', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%"));
        }
        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            if (in_array($status, self::STATUSES, true)) $query->where('status', $status);
        }
        if ($request->filled('currency_code')) {
            $query->where('currency_code', strtoupper(trim((string) $request->input('currency_code'))));
        }

        return view('loans.products.index', [
            'records' => $query->orderByDesc('id')->paginate(20)->withQueryString(),
            'statuses' => self::STATUSES,
        ]);
    }

    public function create(): View
    {
        $this->access->manage('loans.products.create');
        return view('loans.products.create', $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('loans.products.create');
        \App\Services\Tenancy\ReferenceNumberGenerator::acceptSuggestion($request, 'code');
        $code = $request->validate(['code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\/-]+$/',
            Rule::unique('loan_products', 'code')->where('tenant_id', $this->access->id())]])['code'] ?? null;
        [$productData, $feeRows] = $this->validatedInput($request);
        $productData['tenant_id'] = $this->access->id();

        $record = DB::transaction(function () use ($productData, $feeRows, $code) {
            // The code is set once at creation (typed, or the next loan product Number sequence value) and never changes.
            $product = LoanProduct::query()->create(array_merge($productData, [
                'code' => filled($code) ? $code : app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $productData['tenant_id'], 'loan_product'),
            ]));
            $this->saveFees($product, $feeRows);
            return $product;
        });

        return redirect()->route('loans.products.show', $record->id)
            ->with('success', 'Loan product created successfully.');
    }

    public function show(int $id): View
    {
        $this->access->manage('loans.products.view');
        $record = $this->findProduct($id)->load(['loanProductFees' => fn ($q) => $q->orderBy('id')]);
        $accountIds = $record->loanProductFees->pluck('gl_account_id')->filter()->unique()->all();
        $accountsById = ChartOfAccount::query()
            ->where('tenant_id', $this->access->id())
            ->whereIn('id', $accountIds)
            ->get(['id', 'account_code', 'account_name'])
            ->keyBy('id');

        return view('loans.products.show', compact('record', 'accountsById'));
    }

    public function edit(int $id): View
    {
        $this->access->manage('loans.products.update');
        $record = $this->findProduct($id)->load(['loanProductFees' => fn ($q) => $q->orderBy('id')]);
        return view('loans.products.edit', array_merge($this->formData(), compact('record')));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('loans.products.update');
        $record = $this->findProduct($id);
        [$productData, $feeRows] = $this->validatedInput($request, $record);

        DB::transaction(function () use ($record, $productData, $feeRows) {
            $record->update($productData);
            $this->saveFees($record, $feeRows);
        });

        return redirect()->route('loans.products.show', $record->id)
            ->with('success', 'Loan product updated successfully.');
    }

    /**
     * Validates both tables. Product fee IDs are subsequently checked against
     * the current product; neither tenant_id nor loan_product_id is user-controlled.
     */
    private function validatedInput(Request $request, ?LoanProduct $record = null): array
    {
        $tenantId = $this->access->id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', \App\Support\FormOptions::currencyRule($record?->currency_code, $tenantId)],
            'min_principal' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'max_principal' => ['required', 'numeric', 'gte:min_principal', 'max:9999999999999999'],
            'min_term' => ['required', 'integer', 'min:1'],
            'max_term' => ['required', 'integer', 'gte:min_term'],
            'term_unit' => ['required', Rule::in(self::TERM_UNITS)],
            'interest_method' => ['required', Rule::in(self::INTEREST_METHODS)],
            'annual_interest_rate' => ['required', 'numeric', 'min:0', 'max:999999'],
            'repayment_frequency' => ['required', Rule::in(self::FREQUENCIES)],
            'grace_period_days' => ['required', 'integer', 'min:0'],
            'penalty_method' => ['nullable', Rule::in(self::PENALTY_METHODS)],
            'penalty_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'allow_early_repayment' => ['required', 'boolean'],
            'allow_rescheduling' => ['required', 'boolean'],
            'requires_guarantor' => ['required', 'boolean'],
            'requires_collateral' => ['required', 'boolean'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'fees' => ['sometimes', 'array', 'max:100'],
            'fees.*.id' => ['nullable', 'integer', Rule::exists('loan_product_fees', 'id')->where('tenant_id', $tenantId)],
            'fees.*.name' => ['required', 'string', 'max:255'],
            'fees.*.calculation_method' => ['required', Rule::in(self::FEE_METHODS)],
            'fees.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            'fees.*.percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fees.*.charge_event' => ['required', Rule::in(self::FEE_EVENTS)],
            'fees.*.gl_account_id' => ['nullable', 'integer', Rule::exists((new ChartOfAccount())->getTable(), 'id')->where('tenant_id', $tenantId)],
            'fees.*.is_refundable' => ['required', 'boolean'],
            'fees.*.active' => ['required', 'boolean'],
        ]);

        $feeRows = $data['fees'] ?? [];
        unset($data['fees']);
        $data['currency_code'] = strtoupper($data['currency_code']);
        $data['penalty_method'] = $data['penalty_method'] ?? 'none';
        if ($data['penalty_method'] === 'none') $data['penalty_rate'] = null;
        if ($data['penalty_method'] !== 'none' && !isset($data['penalty_rate'])) {
            throw ValidationException::withMessages(['penalty_rate' => 'Enter the penalty rate or fixed amount.']);
        }
        // The GL mapping JSON is no longer edited (posting never read it); saving keeps the stored value.
        unset($data['gl_mapping']);

        $seenIds = [];
        foreach ($feeRows as $index => &$fee) {
            // Neither fee_code nor loan_product_id is accepted from the form.
            // Existing fee codes remain unchanged on update.
            if (isset($fee['id'])) {
                $feeId = (int) $fee['id'];
                if (isset($seenIds[$feeId])) {
                    throw ValidationException::withMessages([
                        "fees.{$index}.id" => 'The same fee was submitted more than once.',
                    ]);
                }
                $seenIds[$feeId] = true;
                if (!$record || !LoanProductFee::query()
                    ->where('tenant_id', $tenantId)
                    ->where('loan_product_id', $record->id)
                    ->whereKey($feeId)->exists()) {
                    throw ValidationException::withMessages([
                        "fees.{$index}.id" => 'The selected fee does not belong to this loan product.',
                    ]);
                }
            }
            if ($fee['calculation_method'] === 'fixed') {
                if (!isset($fee['amount'])) {
                    throw ValidationException::withMessages([
                        "fees.{$index}.amount" => 'Enter the fixed fee amount.',
                    ]);
                }
                $fee['percentage'] = null;
            } else {
                if (!isset($fee['percentage'])) {
                    throw ValidationException::withMessages([
                        "fees.{$index}.percentage" => 'Enter the percentage fee.',
                    ]);
                }
                $fee['amount'] = null;
            }
            $fee['gl_account_id'] = $fee['gl_account_id'] ?? null;
        }
        unset($fee);

        return [$data, $feeRows];
    }

    private function saveFees(LoanProduct $product, array $feeRows): void
    {
        foreach ($feeRows as $fee) {
            $id = $fee['id'] ?? null;
            unset($fee['id']);
            // An omitted existing fee is deliberately left unchanged, never deleted.
            if ($id) {
                $existing = LoanProductFee::query()
                    ->where('tenant_id', $this->access->id())
                    ->where('loan_product_id', $product->id)
                    ->findOrFail($id);
                $existing->update($fee);
            } else {
                $newFee = LoanProductFee::query()->create(array_merge($fee, [
                    'tenant_id' => $this->access->id(),
                    'loan_product_id' => $product->id,
                    'fee_code' => 'TMP-FEE-' . Str::ulid(),
                ]));
                $newFee->update([
                    'fee_code' => $this->generatedCode('loan_product_fees', 'fee_code', 'FEE', $newFee->id),
                ]);
            }
        }
    }

    /**
     * Produce readable, immutable codes from database IDs.
     * The ID is globally unique for its table, including concurrent inserts.
     * Avoid conflicts with any older, manually assigned codes in this tenant.
     */
    private function generatedCode(string $table, string $column, string $prefix, int $id): string
    {
        $code = $prefix . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $tenantId = $this->access->id();

        if (DB::table($table)->where('tenant_id', $tenantId)
            ->where($column, $code)->where('id', '!=', $id)->exists()) {
            $code .= '-' . Str::upper(Str::random(8));
        }

        return $code;
    }

    private function findProduct(int $id): LoanProduct
    {
        return LoanProduct::query()->where('tenant_id', $this->access->id())->findOrFail($id);
    }

    private function formData(): array
    {
        return [
            'statuses' => self::STATUSES,
            'termUnits' => self::TERM_UNITS,
            'interestMethods' => self::INTEREST_METHODS,
            'frequencies' => self::FREQUENCIES,
            'penaltyMethods' => self::PENALTY_METHODS,
            'feeMethods' => self::FEE_METHODS,
            'feeEvents' => self::FEE_EVENTS,
            'accounts' => ChartOfAccount::query()
                ->where('tenant_id', $this->access->id())
                ->orderBy('account_code')
                ->limit(1000)
                ->get(['id', 'account_code', 'account_name']),
        ];
    }
}
