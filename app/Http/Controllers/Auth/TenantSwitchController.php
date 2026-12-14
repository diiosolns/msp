<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Institution selection for users with more than one membership (central domain only).
 * Only active memberships of active institutions can be selected; the choice is stored in
 * session('active_tenant_id') and re-verified by ResolveTenant on every request.
 */
final class TenantSwitchController extends Controller
{
    public function index(Request $request): View
    {
        return view('auth.select-institution', ['institutions' => $this->memberships((int) $request->user()->getAuthIdentifier(), $request),
            'current' => (int) $request->session()->get('active_tenant_id', 0)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['tenant_id' => ['required', 'integer', 'min:1']]);
        $userId = (int) $request->user()->getAuthIdentifier();
        $choice = $this->memberships($userId, $request)->firstWhere('id', (int) $data['tenant_id']);
        if ($choice === null || $choice->status !== 'active') {
            throw ValidationException::withMessages(['tenant_id' => 'You are not an active member of that institution, or it is not active.']);
        }
        $request->session()->put('active_tenant_id', (int) $choice->id);
        Log::info('Institution selected', ['user_id' => $userId, 'tenant_id' => (int) $choice->id]);
        return redirect()->route('tenant.dashboard');
    }

    /** On an institution domain (Phase 9G: possibly shared) only that domain's institutions are offered. */
    private function memberships(int $userId, Request $request)
    {
        $hostTenantIds = ResolveTenant::hostTenantIds($request);
        return DB::table('tenant_users as tu')->join('tenant_institutions as t', 't.id', '=', 'tu.tenant_id')
            ->where('tu.user_id', $userId)->where('tu.status', 'active')
            ->when($hostTenantIds !== null, fn ($q) => $q->whereIn('t.id', $hostTenantIds))
            ->orderBy('t.legal_name')->get(['t.id', 't.legal_name', 't.trading_name', 't.status', 'tu.is_owner']);
    }
}
