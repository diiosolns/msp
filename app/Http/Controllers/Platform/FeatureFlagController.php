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

class FeatureFlagController extends Controller
{
    private const TABLE = 'sys_feature_flags';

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
                    ->orWhere('name', 'like', "%{$term}%");
            });
        }
        if (isset($filters['status'])) $query->where('enabled', $filters['status'] === 'enabled');
        return view('platform.feature-flags.index', [
            'records' => $query->orderBy('code')->paginate(15)->withQueryString(),
            'stats' => ['total' => DB::table(self::TABLE)->count(), 'enabled' => DB::table(self::TABLE)->where('enabled', 1)->count(),],
        ]);
    }

    public function create(): View
    {
        return view('platform.feature-flags.form', ['record' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $id = DB::table(self::TABLE)->insertGetId($this->payload($data) + ['created_at' => now()]);
        Log::notice('Platform feature_flag created', ['id' => $id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.feature-flags.show', $id)->with('success', 'Record created.');
    }

    public function show(string $feature_flag): View
    {
        return view('platform.feature-flags.show', ['record' => $this->find($feature_flag)]);
    }

    public function edit(string $feature_flag): View
    {
        return view('platform.feature-flags.form', ['record' => $this->find($feature_flag)]);
    }

    public function update(Request $request, string $feature_flag): RedirectResponse
    {
        $existing = $this->find($feature_flag);
        $data = $this->validated($request, $existing->id);
        if ($existing->code !== $data['code'] && $this->plansUsing($existing->code)) {
            throw ValidationException::withMessages(['code' => 'This code is assigned to a plan and cannot be renamed.']);
        }
        DB::table(self::TABLE)->where('id', $existing->id)->update($this->payload($data));
        Log::notice('Platform feature_flag updated', ['id' => $existing->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.feature-flags.show', $existing->id)->with('success', 'Record updated.');
    }

    public function destroy(Request $request, string $feature_flag): RedirectResponse
    {
        $existing = $this->find($feature_flag);
        $request->validate(['confirm' => ['required', 'string', Rule::in([$existing->code])]]);
        if ($this->plansUsing($existing->code)) {
            throw ValidationException::withMessages(['confirm' => 'Feature is used by a plan. Disable it instead of deleting.']);
        }
        DB::table(self::TABLE)->where('id', $existing->id)->delete();
        Log::warning('Platform feature_flag deleted', ['id' => $existing->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.feature-flags.index')->with('success', 'Record deleted.');
    }

    private function validated(Request $request, ?int $ignore = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code', '')))]);
        return $request->validate([
            'code' => ['required', 'string', 'max:255', 'regex:/^[A-Z0-9][A-Z0-9_.-]*$/', Rule::unique(self::TABLE, 'code')->ignore($ignore)],
            'name' => ['required', 'string', 'max:255'],
            'enabled' => ['sometimes', 'boolean'],
            'configuration' => ['nullable', 'json', 'max:200000'],
        ]);
    }

    private function payload(array $data): array
    {
        return [
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'enabled' => (int) ($data['enabled'] ?? false),
            'configuration' => filled($data['configuration'] ?? null)
                ? json_encode(json_decode($data['configuration'], true, 512, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR) : null,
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

    private function plansUsing(string $code): bool
    {
        // Do not rename/delete flags that existing subscription plans reference.
        return DB::table('sub_plans')->whereNotNull('features')->get(['features'])->contains(function ($plan) use ($code) {
            $values = json_decode($plan->features, true);
            return is_array($values) && in_array($code, $values, true);
        });
    }

}
