<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\TenantIntegration;
use App\Services\Payments\PaymentWebhookService;
use App\Services\Settlement\ProviderAdapterRegistry;
use App\Services\Settlement\ProviderVerificationFailed;
use App\Services\Settlement\SettlementService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * POST /api/v1/payments/callbacks/{key} — provider settlement callbacks (no session, no user).
 *
 * The institution is resolved only from the integration's unguessable webhook key; nothing in the payload can
 * select a tenant. The integration's adapter verifies the raw body against the configured contract before
 * anything is stored. Duplicates are acknowledged without reprocessing; conflicting redeliveries are refused.
 */
class ProviderCallbackController extends Controller
{
    public function __invoke(Request $request, string $key, ProviderAdapterRegistry $adapters, PaymentWebhookService $webhooks, SettlementService $settlements): JsonResponse
    {
        $integration = TenantIntegration::withoutGlobalScopes()->where('webhook_key', $key)->where('status', 'active')->first();
        if (!$integration) {
            return response()->json(['status' => 'unknown_endpoint'], 404);
        }
        app(TenantContext::class)->set((int) $integration->tenant_id);
        $raw = $request->getContent();
        $headers = collect($request->headers->all())->mapWithKeys(fn ($v, $k) => [strtolower($k) => (string) ($v[0] ?? '')])->all();
        try {
            $verified = $adapters->for($integration)->verifyCallback($integration, $headers, $raw);
        } catch (ProviderVerificationFailed|InvalidArgumentException $e) {
            // Never log the body or headers: they may carry customer data or signatures.
            Log::warning('payments.callback.rejected', ['integration_id' => $integration->id, 'reason' => $e->getMessage()]);
            return response()->json(['status' => 'rejected'], 401);
        }
        $payload = json_decode($raw, true);
        $received = $webhooks->receive($integration, $verified, $raw, is_array($payload) ? $payload : []);
        if ($received['state'] === 'conflict') {
            return response()->json(['status' => 'conflict'], 409);
        }
        if ($received['state'] === 'duplicate' && $received['event']->processed_at) {
            return response()->json(['status' => 'duplicate', 'outcome' => $received['event']->processing_status]);
        }
        $outcome = $settlements->providerEvent($integration, $verified);
        $webhooks->recordOutcome($received['event'], $outcome);
        return response()->json(['status' => $received['state'] === 'duplicate' ? 'duplicate' : 'accepted', 'outcome' => $outcome['status']]);
    }
}
