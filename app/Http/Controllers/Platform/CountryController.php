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

class CountryController extends Controller
{
    private const TABLE = 'sys_countries';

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
                $q->where('iso2', 'like', "%{$term}%")
                    ->orWhere('iso3', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('dial_code', 'like', "%{$term}%");
            });
        }

        return view('platform.countries.index', [
            'records' => $query->orderBy('iso2')->paginate(15)->withQueryString(),
            'stats' => ['total' => DB::table(self::TABLE)->count(), ],
        ]);
    }

    public function create(): View
    {
        return view('platform.countries.form', ['record' => null]);
    }

   public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
    
        $id = DB::table(self::TABLE)->insertGetId(
            $this->payload($data) + [
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    
        Log::notice('Platform country created', [
            'id' => $id,
            'actor_id' => auth()->id(),
        ]);
    
        return redirect()
            ->route('platform.countries.show', $id)
            ->with('success', 'Record created.');
    }

    public function show(string $country): View
    {
        return view('platform.countries.show', ['record' => $this->find($country)]);
    }

    public function edit(string $country): View
    {
        return view('platform.countries.form', ['record' => $this->find($country)]);
    }

    public function update(Request $request, string $country): RedirectResponse
    {
        $existing = $this->find($country);
        $data = $this->validated($request, $existing->id);

        DB::table(self::TABLE)->where('id', $existing->id)->update($this->payload($data));
        Log::notice('Platform country updated', ['id' => $existing->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.countries.show', $existing->id)->with('success', 'Record updated.');
    }

    public function destroy(Request $request, string $country): RedirectResponse
    {
        $existing = $this->find($country);
        $request->validate(['confirm' => ['required', 'string', Rule::in([$existing->iso2])]]);

        DB::table(self::TABLE)->where('id', $existing->id)->delete();
        Log::warning('Platform country deleted', ['id' => $existing->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.countries.index')->with('success', 'Record deleted.');
    }

    private function validated(Request $request, ?int $ignore = null): array
    {
        $request->merge(['iso2' => strtoupper(trim((string) $request->input('iso2', ''))), 'iso3' => strtoupper(trim((string) $request->input('iso3', '')))]);
        return $request->validate([
            'iso2' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/', Rule::unique(self::TABLE, 'iso2')->ignore($ignore)],
            'iso3' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/', Rule::unique(self::TABLE, 'iso3')->ignore($ignore)],
            'name' => ['required', 'string', 'max:255'],
            'dial_code' => ['nullable', 'string', 'max:20', 'regex:/^\+[0-9]{1,6}$/'],
        ]);
    }

    private function payload(array $data): array
    {
        return [
            'iso2' => strtoupper(trim($data['iso2'])),
            'iso3' => strtoupper(trim($data['iso3'])),
            'name' => trim($data['name']),
            'dial_code' => $data['dial_code'] ?? null,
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
