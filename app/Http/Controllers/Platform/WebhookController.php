<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebhookController extends Controller
{
    public function __construct(private PlatformAuditService $audit) {}

    public function index(Request $request)
    {
        $this->audit->table('sys_webhook_subscriptions');
        $request->validate(['search' => 'nullable|string|max:150', 'tenant_id' => 'nullable|integer|min:1', 'active' => 'nullable|in:0,1']);
        $q = DB::table('sys_webhook_subscriptions');
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $q->where(fn($x) => $x->where('event_type', 'like', $term)->orWhere('target_url', 'like', $term));
        }
        if ($request->filled('tenant_id')) $q->where('tenant_id', $request->integer('tenant_id'));
        if ($request->filled('active')) $q->where('active', $request->input('active'));
        return view('platform.webhooks.index', ['records' => $q->orderByDesc('id')->paginate(20)->withQueryString(), 'tenants' => $this->audit->tenantOptions()]);
    }

    public function show(int $id)
    {
        $record = $this->find($id);
        $this->audit->table('sys_webhook_deliveries');
        $deliveries = DB::table('sys_webhook_deliveries')->where('subscription_id', $id)->where('tenant_id', $record->tenant_id)
            ->orderByDesc('id')->paginate(10)->withQueryString();
        return view('platform.webhooks.show', ['record' => $record, 'deliveries' => $deliveries, 'policy' => $this->audit->safeJson($record->retry_policy)]);
    }

    public function create()
    {
        return view('platform.webhooks.form', ['record' => null, 'tenants' => $this->audit->tenantOptions()]);
    }

    public function store(Request $request)
    {
        $data = $this->validateInput($request);
        $secret = Str::random(64);
        $id = DB::table('sys_webhook_subscriptions')->insertGetId([
            'tenant_id' => $data['tenant_id'], 'event_type' => $data['event_type'], 'target_url' => $data['target_url'],
            'secret_encrypted' => Crypt::encryptString($secret), 'active' => (bool)($data['active'] ?? false),
            'retry_policy' => $data['retry_policy'] ?? null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record((int)$data['tenant_id'], 'webhook.created', 'sys_webhook_subscriptions', $id, ['event_type' => $data['event_type']]);
        return redirect()->route('platform.webhooks.show', $id)->with('success', 'Webhook subscription created.')
            ->with('new_webhook_secret', $secret);
    }

    public function edit(int $id)
    {
        return view('platform.webhooks.form', ['record' => $this->find($id), 'tenants' => $this->audit->tenantOptions()]);
    }

    public function update(Request $request, int $id)
    {
        $record = $this->find($id);
        $data = $this->validateInput($request, $record);
        DB::table('sys_webhook_subscriptions')->where('id', $id)->update([
            'event_type' => $data['event_type'], 'target_url' => $data['target_url'],
            'retry_policy' => $data['retry_policy'] ?? null, 'active' => (bool)($data['active'] ?? false), 'updated_at' => now(),
        ]);
        $this->audit->record((int)$record->tenant_id, 'webhook.updated', 'sys_webhook_subscriptions', $id, ['event_type' => $data['event_type'], 'active' => (bool)($data['active'] ?? false)]);
        return redirect()->route('platform.webhooks.show', $id)->with('success', 'Webhook subscription updated.');
    }

    public function destroy(int $id)
    {
        $record = $this->find($id);
        if (DB::table('sys_webhook_deliveries')->where('subscription_id', $id)->exists()) {
            return back()->withErrors(['delete' => 'Webhook has delivery history. Disable it instead of deleting it.']);
        }
        DB::table('sys_webhook_subscriptions')->where('id', $id)->delete();
        $this->audit->record((int)$record->tenant_id, 'webhook.deleted', 'sys_webhook_subscriptions', $id, ['event_type' => $record->event_type]);
        return redirect()->route('platform.webhooks.index')->with('success', 'Webhook subscription deleted.');
    }

    private function find(int $id): object
    {
        $this->audit->table('sys_webhook_subscriptions');
        $record = DB::table('sys_webhook_subscriptions')->where('id', $id)->first();
        abort_unless($record, 404);
        return $record;
    }

    private function validateInput(Request $request, ?object $record = null): array
    {
        $rules = [
            'event_type' => ['required', 'string', 'max:255', \App\Support\FormOptions::rule(\App\Support\FormOptions::webhookEvents(), $record->event_type ?? null)],
            'target_url' => ['required', 'url:https', 'max:255', function ($attribute, $value, $fail) {
                $host = strtolower((string) parse_url($value, PHP_URL_HOST));
                if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || !$host ||
                    filter_var($host, FILTER_VALIDATE_IP)) {
                    $fail('Use a publicly accessible HTTPS hostname, not an IP address or internal hostname.');
                }
            }],
            'active' => 'nullable|boolean', 'retry_policy' => 'nullable|json|max:10000',
        ];
        if (!$record) $rules['tenant_id'] = ['required', 'integer', Rule::exists('tenant_institutions', 'id')];
        $data = $request->validate($rules);
        if ($record) $data['tenant_id'] = $record->tenant_id;
        return $data;
    }
}
