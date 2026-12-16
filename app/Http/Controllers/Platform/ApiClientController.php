<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ApiClientController extends Controller
{
    public function __construct(private PlatformAuditService $audit) {}

    public function index(Request $request)
    {
        $this->audit->table('sys_api_clients');
        $request->validate(['search' => 'nullable|string|max:150', 'tenant_id' => 'nullable|integer|min:1', 'status' => 'nullable|in:active,revoked,expired']);
        $q = DB::table('sys_api_clients');
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $q->where(fn($x) => $x->where('name', 'like', $term)->orWhere('client_key', 'like', $term));
        }
        if ($request->filled('tenant_id')) $q->where('tenant_id', $request->integer('tenant_id'));
        if ($request->input('status') === 'active') $q->whereNull('revoked_at')->where(fn($x) => $x->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        if ($request->input('status') === 'revoked') $q->whereNotNull('revoked_at');
        if ($request->input('status') === 'expired') $q->whereNull('revoked_at')->whereNotNull('expires_at')->where('expires_at', '<=', now());
        return view('platform.api-clients.index', ['records' => $q->orderByDesc('id')->paginate(20)->withQueryString(), 'tenants' => $this->audit->tenantOptions()]);
    }

    public function show(int $id)
    {
        $record = $this->find($id);
        return view('platform.api-clients.show', ['record' => $record, 'abilities' => $this->audit->safeJson($record->abilities), 'allowedIps' => $this->audit->safeJson($record->allowed_ips)]);
    }

    public function create()
    {
        return view('platform.api-clients.form', ['record' => null, 'tenants' => $this->audit->tenantOptions()]);
    }

    public function store(Request $request)
    {
        $data = $this->validateInput($request);
        $secret = Str::random(64);
        $key = 'mms_'.Str::lower(Str::random(32));
        $id = DB::table('sys_api_clients')->insertGetId([
            'tenant_id' => $data['tenant_id'], 'name' => $data['name'], 'client_key' => $key,
            'secret_hash' => Hash::make($secret), 'abilities' => json_encode($this->lines($data['abilities'] ?? ''), JSON_THROW_ON_ERROR),
            'allowed_ips' => json_encode($this->lines($data['allowed_ips'] ?? ''), JSON_THROW_ON_ERROR),
            'expires_at' => $data['expires_at'] ?? null, 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record((int)$data['tenant_id'], 'api_client.created', 'sys_api_clients', $id, ['name' => $data['name']]);
        // Plaintext secret is available only once in the next response. Never persist it in the database.
        return redirect()->route('platform.api-clients.show', $id)->with('success', 'API client created.')
            ->with('new_client_secret', $secret);
    }

    public function edit(int $id)
    {
        return view('platform.api-clients.form', ['record' => $this->find($id), 'tenants' => $this->audit->tenantOptions()]);
    }

    public function update(Request $request, int $id)
    {
        $record = $this->find($id);
        abort_if($record->revoked_at !== null, 422, 'Revoked API clients cannot be edited.');
        $data = $this->validateInput($request, $record);
        DB::table('sys_api_clients')->where('id', $id)->update([
            'name' => $data['name'], 'abilities' => json_encode($this->lines($data['abilities'] ?? ''), JSON_THROW_ON_ERROR),
            'allowed_ips' => json_encode($this->lines($data['allowed_ips'] ?? ''), JSON_THROW_ON_ERROR),
            'expires_at' => $data['expires_at'] ?? null, 'updated_at' => now(),
        ]);
        $this->audit->record((int)$record->tenant_id, 'api_client.updated', 'sys_api_clients', $id, ['name' => $data['name']]);
        return redirect()->route('platform.api-clients.show', $id)->with('success', 'API client updated.');
    }

    public function revoke(int $id)
    {
        $record = $this->find($id);
        if ($record->revoked_at === null) {
            DB::table('sys_api_clients')->where('id', $id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            $this->audit->record((int)$record->tenant_id, 'api_client.revoked', 'sys_api_clients', $id);
        }
        return redirect()->route('platform.api-clients.show', $id)->with('success', 'API client revoked.');
    }

    private function find(int $id): object
    {
        $this->audit->table('sys_api_clients');
        $record = DB::table('sys_api_clients')->where('id', $id)->first();
        abort_unless($record, 404);
        return $record;
    }

    private function validateInput(Request $request, ?object $record = null): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'allowed_ips' => 'nullable|string|max:10000', 'expires_at' => 'nullable|date|after:now',
        ];
        // Abilities come from checkboxes; older clients may still post one ability per line.
        if (is_string($request->input('abilities'))) {
            $request->merge(['abilities' => $this->lines($request->input('abilities'))]);
        }
        $allowedAbilities = array_keys(\App\Support\FormOptions::apiAbilities());
        if ($record) $allowedAbilities = array_merge($allowedAbilities, json_decode($record->abilities ?: '[]', true) ?: []);
        $rules['abilities'] = 'nullable|array';
        $rules['abilities.*'] = ['string', Rule::in(array_values(array_unique($allowedAbilities)))];
        if (!$record) $rules['tenant_id'] = ['required', 'integer', Rule::exists('tenant_institutions', 'id')];
        $data = $request->validate($rules, ['abilities.*.in' => 'Choose abilities from the list.']);
        $data['abilities'] = implode("\n", array_values(array_unique($data['abilities'] ?? [])));
        foreach (['allowed_ips'] as $field) {
            $list = $this->lines($data[$field] ?? '');
            if ($field === 'allowed_ips') {
                foreach ($list as $ip) {
                    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['allowed_ips' => 'Enter valid IP addresses, one per line.']);
                    }
                }
            }
        }
        if ($record) $data['tenant_id'] = $record->tenant_id;
        return $data;
    }

    private function lines(string $value): array
    {
        // One item per line; no JSON interpretation required from administrator.
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $value)))));
    }
}
