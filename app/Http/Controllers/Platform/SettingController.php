<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class SettingController extends Controller
{
    private const TABLE = 'sys_settings';

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'secret' => ['nullable', Rule::in(['yes', 'no'])],
        ]);
        $query = DB::table(self::TABLE);
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn ($q) => $q->where('key', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%"));
        }
        if (isset($filters['secret'])) $query->where('is_secret', $filters['secret'] === 'yes');
        return view('platform.settings.index', [
            'settings' => $query->orderBy('key')->paginate(15)->withQueryString(),
            'total' => DB::table(self::TABLE)->count(),
            'secrets' => DB::table(self::TABLE)->where('is_secret', 1)->count(),
        ]);
    }

    public function create(): View
    {
        return view('platform.settings.form', ['setting' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $secret = $request->boolean('is_secret');
        if ($secret && blank($request->input('value'))) {
            throw ValidationException::withMessages(['value' => 'A secret value is required.']);
        }
        $id = DB::table(self::TABLE)->insertGetId([
            'key' => $data['key'],
            'description' => $data['description'] ?? null,
            'is_secret' => $secret,
            'value' => $this->encodeValue($data['value'] ?? null, $secret),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Log::notice('Platform setting created', ['setting_id' => $id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.settings.show', $id)->with('success', 'Setting created.');
    }

    public function show(string $setting): View
    {
        return view('platform.settings.show', ['setting' => $this->find($setting)]);
    }

    public function edit(string $setting): View
    {
        return view('platform.settings.form', ['setting' => $this->find($setting)]);
    }

    public function update(Request $request, string $setting): RedirectResponse
    {
        $record = $this->find($setting);
        $data = $this->validated($request, $record);
        $secret = (bool) $record->is_secret;
        if ($request->boolean('is_secret') !== $secret) {
            throw ValidationException::withMessages(['is_secret' => 'Secret classification cannot be changed after creation. Create a new setting instead.']);
        }
        $payload = ['description' => $data['description'] ?? null, 'updated_at' => now()];
        if (!$secret || filled($request->input('value'))) {
            $payload['value'] = $this->encodeValue($data['value'] ?? null, $secret);
        }
        DB::table(self::TABLE)->where('id', $record->id)->update($payload);
        Log::notice('Platform setting updated', ['setting_id' => $record->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.settings.show', $record->id)->with('success', 'Setting updated.');
    }

    public function destroy(Request $request, string $setting): RedirectResponse
    {
        $record = $this->find($setting);
        $request->validate(['confirm_key' => ['required', 'string', Rule::in([$record->key])]]);
        DB::table(self::TABLE)->where('id', $record->id)->delete();
        Log::warning('Platform setting deleted', ['setting_id' => $record->id, 'actor_id' => auth()->id()]);
        return redirect()->route('platform.settings')->with('success', 'Setting deleted.');
    }

    private function find(string $id): object
    {
        abort_unless(ctype_digit($id) && (int) $id > 0, 404);
        $record = DB::table(self::TABLE)->where('id', $id)->first();
        abort_unless($record, 404);
        return $record;
    }

    private function validated(Request $request, ?object $record = null): array
    {
        $request->merge(['key' => trim((string) $request->input('key', $record->key ?? ''))]);
        return $request->validate([
            'key' => [Rule::requiredIf(!$record), 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.-]*$/',
                $record ? Rule::in([$record->key]) : Rule::unique(self::TABLE, 'key')],
            'description' => ['nullable', 'string', 'max:10000'],
            'is_secret' => ['sometimes', 'boolean'],
            'value' => [$record && $record->is_secret ? 'nullable' : 'required', 'string', 'max:200000',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->boolean('is_secret') || blank($value)) return;
                    try { json_decode($value, true, 512, JSON_THROW_ON_ERROR); }
                    catch (\JsonException $e) { $fail('Enter valid JSON (for a string, include double quotes).'); }
                }],
        ]);
    }

    private function encodeValue(?string $value, bool $secret): ?string
    {
        if ($value === null || $value === '') return null;
        return $secret
            ? json_encode(Crypt::encryptString($value), JSON_THROW_ON_ERROR)
            : json_encode(json_decode($value, true, 512, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR);
    }
}
