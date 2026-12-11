<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportAccess;
use App\Services\Reports\ReportBranding;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportExportStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** Secure institution/branch reporting workbench. Read-only except export audit logging. */
final class ReportController extends Controller
{
    public function __construct(
        private readonly ReportAccess $access,
        private readonly ReportBuilder $builder,
        private readonly ReportCatalog $catalog,
        private readonly ReportBranding $branding,
        private readonly ReportExportStore $exportsStore,
    ) {}

    private function validated(Request $request): array
    {
        return $this->builder->filters($request->validate([
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
        ]));
    }

    private function common(string $type, array $filters): array
    {
        return [
            'type' => $type,
            'definition' => $this->catalog->definition($type),
            'filters' => $filters,
            'branches' => $this->access->branches(),
            'ownerScope' => $this->access->owner(),
            'canExport' => $this->access->canExport($type),
            'branding' => $this->branding->details($filters['branch_id']),
        ];
    }

    public function index(): \Illuminate\Contracts\View\View
    {
        $available = [];
        foreach (ReportCatalog::DEFINITIONS as $type => $definition) {
            if ($this->access->canView($type)) $available[$type] = $definition;
        }
        // reports.view opens the hub (it is what the sidebar checks); each report needs its own code.
        abort_unless($this->access->canGeneral(), 403, 'Reporting access required.');
        return view('reports.index', [
            'available' => $available,
            'canSeeExports' => collect(array_keys($available))->contains(fn($t) => $this->access->canExport($t)),
            'ownerScope' => $this->access->owner(),
            'branches' => $this->access->branches(),
        ]);
    }

    public function portfolio(Request $request) { return $this->preview('portfolio', $request); }
    public function arrears(Request $request) { return $this->preview('arrears', $request); }
    public function savings(Request $request) { return $this->preview('savings', $request); }
    public function accounting(Request $request) { return $this->preview('accounting', $request); }
    public function regulatory(Request $request) { return $this->preview('regulatory', $request); }
    public function clients(Request $request) { return $this->preview('clients', $request); }
    public function branches(Request $request) { return $this->preview('branches', $request); }

    private function preview(string $type, Request $request): \Illuminate\Contracts\View\View
    {
        $this->access->assertView($type);
        $filters = $this->validated($request);
        $definition = $this->catalog->definition($type);
        $perPage = (int) config('reporting.preview_page_size', 25);
        if ($type === 'regulatory') {
            $all = $this->builder->rows($type, $filters, 100);
            $page = max(1, (int) $request->integer('page', 1));
            $records = new LengthAwarePaginator($all->forPage($page, $perPage)->values(),
                $all->count(), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()]);
        } else {
            $records = $this->builder->query($type, $filters)->orderBy($definition['table'].'.id')
                ->paginate($perPage)->withQueryString();
            $records->getCollection()->transform(fn($row) => $this->builder->displayRow($type, $row));
        }
        return view('reports.show', $this->common($type, $filters) + [
            'records' => $records,
            'summary' => $this->builder->summary($type, $filters),
            'headings' => array_keys($definition['fields']),
        ]);
    }

    public function exports(Request $request): \Illuminate\Contracts\View\View
    {
        // owner() is institution-wide reach, not a permission: the export permission is always required.
        abort_unless(collect(array_keys(ReportCatalog::DEFINITIONS))
            ->contains(fn ($t) => $this->access->canExport($t)), 403);

        $logs = null;
        if (Schema::hasTable('report_exports')) {
            // NULL tenant_id records are platform/global records, never tenant-visible.
            $query = DB::table('report_exports')->where('tenant_id', $this->access->tenantId());
            if (!$this->access->owner()) {
                $query->where('requested_by', $this->access->userId());
            }
            $logs = $query->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(25)->withQueryString();
            $logs->getCollection()->transform(function ($record) {
                $record->filter_data = json_decode((string) ($record->filters ?? ''), true) ?: [];
                $record->export_format = strtolower((string) ($record->filter_data['format']
                    ?? pathinfo((string) ($record->file_path ?? ''), PATHINFO_EXTENSION)));
                return $record;
            });
        }
        return view('reports.exports', [
            'logs' => $logs,
            'ownerScope' => $this->access->owner(),
        ]);
    }

    /** Download an existing private export, after rechecking institution and user rights. */
    public function downloadExisting(string $export)
    {
        abort_unless(ctype_digit($export) && (int) $export > 0, 404);
        $this->access->tenantId();
        abort_unless(Schema::hasTable('report_exports'), 404);

        $query = DB::table('report_exports')
            ->where('id', (int) $export)
            ->where('tenant_id', $this->access->tenantId())
            ->where('status', 'completed');
        if (!$this->access->owner()) {
            $query->where('requested_by', $this->access->userId());
        }
        $record = $query->first();
        abort_unless($record, 404);
        abort_if($record->expires_at && now()->greaterThan($record->expires_at), 410, 'Export has expired. Generate a new report.');

        $this->catalog->definition((string) $record->report_type);
        $this->access->assertExport((string) $record->report_type);
        $filters = json_decode((string) ($record->filters ?? ''), true) ?: [];
        $branchId = isset($filters['branch_id']) && $filters['branch_id'] !== null
            ? (int) $filters['branch_id'] : null;
        if (!$this->access->owner()) {
            // A branch user may not download an institution-wide export.
            abort_unless($branchId !== null, 403);
        }
        $this->access->assertBranchScopeAvailable($branchId);

        $path = (string) ($record->file_path ?? '');
        $format = strtolower((string) ($filters['format'] ?? pathinfo($path, PATHINFO_EXTENSION)));
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);
        abort_unless($this->exportsStore->isSafePath($path, $this->access->tenantId())
            && Storage::disk('local')->exists($path), 404, 'Export file unavailable.');
        $filename = (string) $record->report_type.'-'.(int) $record->id.'.'.$format;
        return Storage::disk('local')->download($path, $filename, [
            'Content-Type' => $this->contentType($format),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Generate a complete file before sending headers (fixes CSV streaming failures). */
    public function download(string $type, string $format, Request $request)
    {
        $this->catalog->definition($type);
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);
        $this->access->assertExport($type);
        $filters = $this->validated($request);
        $limit = (int) config('reporting.max_'.$format.'_rows', $format === 'pdf' ? 500 : 20000);
        $count = $this->builder->total($type, $filters);
        abort_if($count > $limit, 422, "Report contains {$count} records; {$format} limit is {$limit}. Narrow the filters.");

        $definition = $this->catalog->definition($type);
        $branding = $this->branding->details($filters['branch_id']);
        $headings = array_keys($definition['fields']);
        $name = $type.'-'.now()->format('Ymd-His').'.'.$format;
        $temp = tempnam(sys_get_temp_dir(), 'msp-report-');
        abort_unless($temp !== false, 500, 'Cannot create export file. Check server temporary directory permissions.');

        try {
            if ($format === 'csv') {
                $this->writeCsv($temp, $type, $filters, $headings);
            } elseif ($format === 'pdf') {
                $rows = $this->builder->rows($type, $filters, $limit);
                $pdf = Pdf::loadView('reports.pdf', [
                    'rows' => $rows, 'headings' => $headings, 'definition' => $definition,
                    'branding' => $branding, 'filters' => $filters,
                    'summary' => $this->builder->summary($type, $filters),
                    'generatedAt' => now(), 'type' => $type,
                ])->setPaper('a4', 'landscape');
                abort_unless(file_put_contents($temp, $pdf->output()) !== false, 500, 'Unable to write PDF report.');
            } else {
                $rows = $this->builder->rows($type, $filters, $limit);
                $this->writeExcel($temp, $type, $rows, $headings, $branding);
            }

            // Files are kept on Laravel's private local disk, never under public/.
            $tenantId = $this->access->tenantId();
            $path = 'reports/tenant-'.$tenantId.'/'.now()->format('Y/m').'/'.Str::random(32).'.'.$format;
            $input = fopen($temp, 'rb');
            abort_unless($input !== false, 500, 'Unable to read generated report.');
            try {
                $saved = Storage::disk('local')->put($path, $input);
            } finally {
                fclose($input);
            }
            abort_unless($saved, 500, 'Unable to save generated report to private storage.');
        } finally {
            if (is_file($temp)) @unlink($temp);
        }

        // Audit logging must never corrupt a successfully generated CSV/download.
        // The preflight SQL in this package makes audit persistence reliable.
        try {
            $this->exportsStore->recordCompleted($type, $format, $filters, $count, $path);
        } catch (\Throwable $exception) {
            Log::error('Report generated but report_exports audit insert failed', [
                'tenant_id' => $this->access->tenantId(), 'report_type' => $type,
                'format' => $format, 'error' => $exception->getMessage(),
            ]);
        }

        return Storage::disk('local')->download($path, $name, [
            'Content-Type' => $this->contentType($format),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function writeCsv(string $path, string $type, array $filters, array $headings): void
    {
        $stream = fopen($path, 'wb');
        abort_unless($stream !== false, 500, 'Cannot open CSV export file.');
        try {
            // UTF-8 BOM makes Swahili/Unicode characters readable in Excel.
            if (fwrite($stream, "\xEF\xBB\xBF") === false || fputcsv($stream, $headings) === false) {
                throw new \RuntimeException('Unable to write CSV header.');
            }
            foreach ($this->builder->cursor($type, $filters) as $row) {
                if (fputcsv($stream, array_map(fn ($value) => $this->safeCell($value), array_values($row))) === false) {
                    throw new \RuntimeException('Unable to write CSV report row.');
                }
            }
        } finally {
            fclose($stream);
        }
    }

    private function writeExcel(string $path, string $type, \Illuminate\Support\Collection $rows,
                                array $headings, array $branding): void
    {
        $spreadsheet = new Spreadsheet();
        try {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr(ucfirst($type), 0, 31));
            $lastCol = Coordinate::stringFromColumnIndex(count($headings));
            $sheet->mergeCells('A1:'.$lastCol.'1');
            $sheet->setCellValue('A1', $branding['institution']);
            $sheet->mergeCells('A2:'.$lastCol.'2');
            $sheet->setCellValue('A2', $this->catalog->definition($type)['title'].' | '.($branding['branch'] ?: 'Authorized institution scope'));
            $sheet->mergeCells('A3:'.$lastCol.'3');
            $sheet->setCellValue('A3', 'Generated '.now()->format('Y-m-d H:i').' | Currency '.$branding['currency']);
            $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(15);
            $sheet->getStyle('A5:'.$lastCol.'5')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle('A5:'.$lastCol.'5')->getFill()->setFillType('solid')->getStartColor()->setRGB('17365D');
            foreach ($headings as $i => $heading) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).'5', $heading);
            }
            foreach ($rows as $i => $row) {
                foreach (array_values($row) as $j => $value) {
                    $sheet->getCell(Coordinate::stringFromColumnIndex($j + 1).($i + 6))
                        ->setValueExplicit($this->safeCell($value), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
            $sheet->freezePane('A6');
            $sheet->setAutoFilter('A5:'.$lastCol.max(6, 5 + $rows->count()));
            foreach (range(1, count($headings)) as $i) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(24);
            }
            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function safeCell(mixed $value): string
    {
        $v = (string) ($value ?? '');
        return is_numeric($v) ? $v : (preg_match('/^\s*[=+@\-\t\r]/u', $v) ? "'".$v : $v);
    }

    private function contentType(string $format): string
    {
        return match ($format) {
            'csv' => 'text/csv; charset=UTF-8',
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }
}
