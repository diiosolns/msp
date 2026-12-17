<?php
namespace App\Http\Controllers\Savings;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Savings\Concerns\SavingsFilters;
use App\Models\Savings\SavingsProduct;
use App\Services\Savings\{SavingsAccess, SavingsProductService};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SavingsProductController extends Controller
{
    use SavingsFilters;
    public function __construct(private readonly SavingsAccess $scope, private readonly SavingsProductService $service) {}
    public function index(Request $request)
    {
        $this->scope->authorize('savings.products.view'); $f = $this->filters($request);
        $q = SavingsProduct::query()->where('tenant_id', $this->scope->tenantId())->withCount('savingsAccounts');
        if (!empty($f['search'])) $q->where(fn ($q) => $q->where('name','like','%'.$f['search'].'%')->orWhere('code','like','%'.$f['search'].'%'));
        if (!empty($f['status'])) $q->where('status', $f['status']);
        return view('savings.products.index', ['records'=>$q->orderBy('name')->paginate($this->pageSize($f))->withQueryString(), 'canCreate'=>$this->scope->can('savings.products.create')]);
    }
    public function show(int $product)
    {
        $this->scope->authorize('savings.products.view');
        return view('savings.products.show', ['record'=>SavingsProduct::query()->where('tenant_id',$this->scope->tenantId())->withCount('savingsAccounts')->findOrFail($product)]);
    }
    public function create()
    {
        $this->scope->authorize('savings.products.create');
        return view('savings.products.create');
    }
    public function store(Request $request)
    {
        $data = $this->validateProduct($request);
        $record = $this->service->create($data);
        return redirect()->route('savings.products.show', $record->id)->with('success','Savings product created.');
    }
    public function edit(int $product)
    {
        $this->scope->authorize('savings.products.update');
        return view('savings.products.edit', ['record'=>SavingsProduct::query()->where('tenant_id',$this->scope->tenantId())->findOrFail($product)]);
    }
    public function update(Request $request, int $product)
    {
        $record = $this->service->update($product, $this->validateProduct($request, $product));
        return redirect()->route('savings.products.show', $record->id)->with('success','Savings product updated.');
    }
    /** Phase 7: new values must be terms V1 can apply; an unchanged legacy value is kept as it is (shown as unsupported). */
    private function supported(string $field, ?int $id, callable $ok, string $hint): \Closure
    {
        $current = $id ? SavingsProduct::query()->where('tenant_id', $this->scope->tenantId())->whereKey($id)->value($field) : null;
        return function (string $attribute, mixed $value, \Closure $fail) use ($current, $ok, $hint) {
            if (!$ok((string) $value) && (string) $value !== (string) $current) {
                $fail("Unsupported value; use {$hint}.");
            }
        };
    }
    private function validateProduct(Request $request, ?int $id = null): array
    {
        $this->scope->authorize($id ? 'savings.products.update' : 'savings.products.create');
        \App\Services\Tenancy\ReferenceNumberGenerator::acceptSuggestion($request, 'code');
        $codeRule = Rule::unique('savings_products', 'code')->where('tenant_id', $this->scope->tenantId());
        if ($id) $codeRule->ignore($id);
        $current = $id ? \Illuminate\Support\Facades\DB::table('savings_products')->where('tenant_id', $this->scope->tenantId())->where('id', $id)->first(['product_type', 'currency_code']) : null;
        return $request->validate([
            'code'=>['nullable','string','max:40',$codeRule], 'name'=>['required','string','max:160'],
            'product_type'=>['required','string','max:60',\App\Support\FormOptions::rule(\App\Support\FormOptions::savingsProductTypes(), $current?->product_type)],
            'currency_code'=>['required','string','size:3',\App\Support\FormOptions::currencyRule($current?->currency_code, $this->scope->tenantId())],
            'min_opening_balance'=>['required','numeric','min:0','decimal:0,4'],
            'min_balance'=>['required','numeric','min:0','decimal:0,4','lte:min_opening_balance'],
            'annual_interest_rate'=>['required','numeric','between:0,100','decimal:0,8'],
            'interest_calculation'=>['required','string','max:60',$this->supported('interest_calculation', $id, fn ($v) => \App\Services\Savings\SavingsTerms::calculation($v) !== null, 'daily_balance or none')],
            'interest_posting_frequency'=>['required','string','max:60',$this->supported('interest_posting_frequency', $id, fn ($v) => \App\Services\Savings\SavingsTerms::frequency($v) !== null, 'monthly, quarterly, semi_annually or annually')],
            'withdrawal_limit'=>['nullable','integer','min:0'],
            'withdrawal_fee'=>['nullable','numeric','min:0','decimal:0,4'],
            'status'=>['required',Rule::in(['active','inactive'])],
        ]);
    }
}
