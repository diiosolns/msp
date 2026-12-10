<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use App\Models\System\Currency;

class CurrencyController extends Controller
{
    private const TABLE = 'sys_currencies';

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'enabled', 'disabled'])],
        ]);
        $query = DB::table(self::TABLE);
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(function ($q) use ($term) {
                $q->where('code', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('symbol', 'like', "%{$term}%");
            });
        }
        if (isset($filters['status'])) $query->where('active', $filters['status'] === 'active');
        return view('platform.currencies.index', [
            'records' => $query->orderBy('code')->paginate(15)->withQueryString(),
            'stats' => ['total' => DB::table(self::TABLE)->count(), 'active' => DB::table(self::TABLE)->where('active', 1)->count(),],
        ]);
    }

    public function create(): View
    {
        return view('platform.currencies.form', ['record' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
    
        $currency = Currency::create($this->payload($data));
    
        Log::notice('Platform currency created', [
            'id' => $currency->id,
            'actor_id' => auth()->id(),
        ]);
    
        return redirect()
            ->route('platform.currencies.show', $currency->id)
            ->with('success', 'Record created.');
    }

    public function show(string $currency): View
    {
        return view('platform.currencies.show', ['record' => $this->find($currency)]);
    }

    public function edit(string $currency): View
    {
        return view('platform.currencies.form', ['record' => $this->find($currency)]);
    }

    public function update(Request $request, string $currency): RedirectResponse
    {
        $existing = $this->find($currency);
        $data = $this->validated($request, $existing->id);
        if ($existing->code !== $data['code'] && (DB::table('sub_plans')->where('currency_code', $existing->code)->exists()
            || DB::table('sub_subscriptions')->where('billing_currency', $existing->code)->exists()
            || DB::table('sub_invoices')->where('currency_code', $existing->code)->exists()
            || DB::table('sub_payments')->where('currency_code', $existing->code)->exists())) {
            throw ValidationException::withMessages(['code' => 'Currency is referenced by plans and cannot be renamed.']);
        }
        DB::table(self::TABLE)->where('id', $existing->id)->update($this->payload($data));
        Log::notice('Platform currency updated', ['id' => $existing->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.currencies.show', $existing->id)->with('success', 'Record updated.');
    }

    public function destroy(Request $request, string $currency): RedirectResponse
    {
        $existing = $this->find($currency);
        $request->validate(['confirm' => ['required', 'string', Rule::in([$existing->code])]]);
        if (DB::table('sub_plans')->where('currency_code', $existing->code)->exists()
            || DB::table('sub_subscriptions')->where('billing_currency', $existing->code)->exists()
            || DB::table('sub_invoices')->where('currency_code', $existing->code)->exists()
            || DB::table('sub_payments')->where('currency_code', $existing->code)->exists()) {
            throw ValidationException::withMessages(['confirm' => 'Currency is referenced by billing records and cannot be deleted. Deactivate it instead.']);
        }
        DB::table(self::TABLE)->where('id', $existing->id)->delete();
        Log::warning('Platform currency deleted', ['id' => $existing->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.currencies.index')->with('success', 'Record deleted.');
    }

    private function validated(Request $request, ?int $ignore = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code', '')))]);
        return $request->validate([
            'code' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/', Rule::unique(self::TABLE, 'code')->ignore($ignore)],
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:20'],
            'decimal_places' => ['required', 'integer', 'between:0,8'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }

    private function payload(array $data): array
    {
        return [
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'symbol' => $data['symbol'] ?? null,
            'decimal_places' => (int) $data['decimal_places'],
            'active' => (int) ($data['active'] ?? false),
            'updated_at' => now(),
        ];
    }

    private function find(string $id): object
    {
        abort_unless(ctype_digit($id) && (int) $id > 0, 404);
        $record = DB::table(self::TABLE)->where('id', $id)->first();
        abort_unless($record, 404);
        return $record;
    }

}
