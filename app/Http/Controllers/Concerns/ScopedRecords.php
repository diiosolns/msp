<?php
namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait ScopedRecords
{
    protected function tenantId(Request $request): int
    {
        // V1-D13: the tenant is the one ResolveTenant established for this request (TenantContext); the request
        // attribute this helper used to read was never set, so every caller would have been refused. The active
        // membership is still re-checked here.
        $id = app(\App\Support\TenantContext::class)->id() ?? $request->attributes->get('tenant_id');
        if (!is_numeric($id) || (int) $id < 1) {
            throw new HttpException(403, 'Tenant context is required. Configure trusted tenant middleware.');
        }
        $id = (int) $id;
        $member = DB::table('tenant_users')->where('tenant_id', $id)
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->where('status', 'active')->exists();
        abort_unless($member, 403, 'No active membership in this institution.');
        return $id;
    }

    protected function scopedQuery(Request $request, string $table, bool $platform = false)
    {
        abort_unless($request->user(), 401);
        if ($platform) {
            abort_unless((bool) $request->user()->is_platform_admin, 403);
            return DB::table($table);
        }
        return DB::table($table)->where('tenant_id', $this->tenantId($request));
    }

    protected function browse(Request $request, string $table, bool $platform = false)
    {
        $query = $this->scopedQuery($request, $table, $platform);
        // Do not return full KYC, payment, or other sensitive records without explicit policy.
        $ability = $platform ? 'platform.view' : 'tenant.view';
        abort_unless(Gate::allows($ability), 403, 'Required authorization policy is not configured or access is denied.');
        return response()->json($query->orderByDesc('id')->paginate(min(max((int) $request->input('per_page', 20), 1), 100)));
    }

    protected function findRecord(Request $request, string $table, int $id, bool $platform = false)
    {
        $ability = $platform ? 'platform.view' : 'tenant.view';
        abort_unless(Gate::allows($ability), 403, 'Required authorization policy is not configured or access is denied.');
        $record = $this->scopedQuery($request, $table, $platform)->where('id', $id)->first();
        abort_unless($record, 404);
        return response()->json($record);
    }

    protected function unavailable(string $operation)
    {
        return response()->json(['message' => $operation.' requires a validated domain service, role/branch policy and transaction tests before activation.'], 501);
    }
}
