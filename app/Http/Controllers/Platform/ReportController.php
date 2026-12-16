<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ReportController extends Controller
{
    public function __construct(private readonly PlatformReportService $reports) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'report_type' => ['nullable', Rule::in(array_keys(PlatformReportService::TYPES))],
            'status' => ['nullable', Rule::in(['processing', 'completed', 'failed'])],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = DB::table('report_exports as e')->leftJoin('tenant_institutions as t', 't.id', '=', 'e.tenant_id')
            ->select('e.*', 't.legal_name as tenant_name');
        if (!empty($filters['search'])) {
            $term = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(function ($q) use ($term) {
                $q->where('t.legal_name', 'like', $term)->orWhere('e.report_type', 'like', $term);
            });
        }
        foreach (['report_type', 'status', 'tenant_id'] as $field) {
            if (!empty($filters[$field])) {
                $query->where('e.'.$field, $filters[$field]);
            }
        }
        $exports = $query->orderByDesc('e.id')->paginate(15)->withQueryString();
        $summary = [
            'total' => DB::table('report_exports')->count(),
            'completed' => DB::table('report_exports')->where('status', 'completed')->count(),
            'processing' => DB::table('report_exports')->where('status', 'processing')->count(),
            'failed' => DB::table('report_exports')->where('status', 'failed')->count(),
        ];
        return view('platform.reports.index', compact('exports', 'summary') + ['types' => $this->reports->types()]);
    }

    public function create(): View
    {
        $tenants = DB::table('tenant_institutions')->orderBy('legal_name')->get(['id', 'legal_name']);
        $types = $this->reports->types();
        $availability = $this->reports->availability();
        $definitions = PlatformReportService::TYPES;
        $statusOptions = $this->reports->statusOptions();
        return view('platform.reports.create', compact('tenants', 'types', 'availability', 'definitions', 'statusOptions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => ['nullable', 'integer', Rule::exists('tenant_institutions', 'id')],
            'report_type' => ['required', Rule::in(array_keys(PlatformReportService::TYPES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
            'status' => ['nullable', 'string', 'max:100'],
        ]);
        $definition = PlatformReportService::TYPES[$data['report_type']];
        $tenantId = isset($data['tenant_id']) ? (int) $data['tenant_id'] : null;
        if ($definition['scope'] === 'tenant' && $tenantId === null) {
            return back()->withInput()->withErrors(['tenant_id' => 'Select an institution for this report.']);
        }
        if ($definition['scope'] === 'platform' && $tenantId !== null) {
            return back()->withInput()->withErrors(['tenant_id' => 'This report is platform-wide; choose All institutions.']);
        }
        if (!($this->reports->availability()[$data['report_type']] ?? false)) {
            return back()->withInput()->withErrors(['report_type' => 'The selected report source is not available.']);
        }
        if (!empty($data['status']) && !isset($definition['status']) && $data['report_type'] !== 'system_logs') {
            return back()->withInput()->withErrors(['status' => 'Status filtering is not supported for this report type.']);
        }
        $filters = array_filter([
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'status' => $data['status'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
        $id = DB::table('report_exports')->insertGetId([
            'tenant_id' => $tenantId, 'report_type' => $data['report_type'],
            'filters' => json_encode($filters, JSON_THROW_ON_ERROR),
            'requested_by' => $request->user()->getAuthIdentifier(), 'status' => 'processing',
            'file_path' => null, 'expires_at' => null, 'completed_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $export = DB::table('report_exports')->where('id', $id)->first();
        try {
            $this->reports->generate($export);
        } catch (Throwable $e) {
            return redirect()->route('platform.reports.show', $id)
                ->with('error', 'Export failed. Check the source table and date range; see application logs for details.');
        }
        Log::info('Platform report created', ['export_id' => $id, 'actor_id' => $request->user()->getAuthIdentifier()]);
        return redirect()->route('platform.reports.show', $id)->with('success', 'Report generated successfully.');
    }

    public function show(int $report): View
    {
        $export = $this->findExport($report);
        $tenant = $export->tenant_id === null ? null : DB::table('tenant_institutions')->where('id', $export->tenant_id)->first(['id', 'legal_name']);
        $filters = json_decode($export->filters ?: '{}', true) ?: [];
        return view('platform.reports.show', compact('export', 'tenant', 'filters') + ['types' => $this->reports->types()]);
    }

    public function download(Request $request, int $report): BinaryFileResponse
    {
        $export = $this->findExport($report);
        abort_unless($export->status === 'completed' && $export->file_path, 404);
        abort_if($export->expires_at && now()->greaterThan($export->expires_at), 410, 'Report has expired.');
        abort_unless(
            str_starts_with($export->file_path, 'platform/reports/'.($export->tenant_id === null ? 'platform-wide' : 'tenant-'.$export->tenant_id).'/')
                && !str_contains($export->file_path, '..')
                && preg_match('/\.csv$/', $export->file_path),
            404
        );
        abort_unless(Storage::disk('local')->exists($export->file_path), 404, 'Export file not found.');
        Log::info('Platform report downloaded', ['export_id' => $report, 'actor_id' => $request->user()->getAuthIdentifier()]);
        return response()->download(
            Storage::disk('local')->path($export->file_path),
            'report-'.$export->report_type.'-'.$export->id.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']
        );
    }

    public function retry(Request $request, int $report): RedirectResponse
    {
        $export = $this->findExport($report);
        abort_unless($export->status === 'failed', 409, 'Only failed exports may be retried.');
        $updated = DB::table('report_exports')->where('id', $report)->where('status', 'failed')
            ->update(['status' => 'processing', 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'Export status changed; refresh and retry.');
        try {
            $this->reports->generate($export);
        } catch (Throwable $e) {
            return back()->with('error', 'Retry failed. Review the source data and application logs.');
        }
        Log::info('Platform report retried', ['export_id' => $report, 'actor_id' => $request->user()->getAuthIdentifier()]);
        return back()->with('success', 'Report generated successfully.');
    }

    public function destroy(Request $request, int $report): RedirectResponse
    {
        $export = $this->findExport($report);
        abort_if($export->status === 'processing', 409, 'Cannot delete a report while it is processing.');
        DB::table('report_exports')->where('id', $report)->delete();
        if ($export->file_path
            && str_starts_with($export->file_path, 'platform/reports/'.($export->tenant_id === null ? 'platform-wide' : 'tenant-'.$export->tenant_id).'/')
            && !str_contains($export->file_path, '..')) {
            Storage::disk('local')->delete($export->file_path);
        }
        Log::warning('Platform report export deleted', ['export_id' => $report, 'actor_id' => $request->user()->getAuthIdentifier()]);
        return redirect()->route('platform.reports.index')->with('success', 'Export record and generated file deleted.');
    }

    private function findExport(int $id): object
    {
        $export = DB::table('report_exports')->where('id', $id)->first();
        abort_unless($export, 404);
        return $export;
    }
}
