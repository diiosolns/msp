<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\TenantDashboardService;
use App\Support\TenantAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DashboardController extends Controller
{
    public function index(Request $request, TenantAccess $access, TenantDashboardService $dashboard): View|Response
    {
        abort_unless($request->user(), 401);
        $context = $dashboard->context($request, $access);
        if (!$context['allowed']) {
            return response()->view('dashboard.denied', ['reason' => 'Your account has no dashboard access for this institution.'], 403);
        }
        $filters = $dashboard->filters($request, $context);
        $data = $dashboard->data($context, $filters);

        return view('dashboard.' . $context['group'], compact('context', 'filters', 'data'));
    }

    public function export(Request $request, TenantAccess $access, TenantDashboardService $dashboard): StreamedResponse
    {
        abort_unless($request->user(), 401);
        $context = $dashboard->context($request, $access);
        abort_unless($context['allowed'] && $context['can_export'], 403, 'Dashboard export permission required.');
        $filters = $dashboard->filters($request, $context);
        $data = $dashboard->data($context, $filters);
        $name = sprintf('dashboard-%s-%s.csv', $context['group'], now()->format('Ymd-His'));

        return response()->streamDownload(static function () use ($context, $filters, $data): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) return;
            fputcsv($out, ['Section', 'Metric', 'Value', 'Notes']);
            $safe = static fn (mixed $v): string => preg_match('/^\s*[=+@\-\t\r]/u', (string) $v) ? "'" . (string) $v : (string) $v;
            foreach (['Institution' => $context['tenant_id'], 'Dashboard' => $context['group'], 'Scope' => $context['scope_label'], 'From' => $filters['from'], 'To' => $filters['to']] as $key => $value) {
                fputcsv($out, ['Filters', $safe($key), $safe($value), '']);
            }
            foreach ($data['cards'] as $card) {
                fputcsv($out, ['Metrics', $safe($card['label']), $safe($card['value'] ?? 'N/A'), $safe($card['note'] ?? '')]);
            }
            foreach ($data['status_rows'] as $row) {
                fputcsv($out, ['Status', $safe($row['label']), $safe($row['value']), '']);
            }
            foreach ($data['trend'] as $row) {
                fputcsv($out, ['Trend', $safe($row['date']), $safe($row['count']), 'New applications']);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
