<?php
namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Services\Audit\{AuditAccess,AuditQueryService};
use Illuminate\Http\Request;

final class AuditController extends Controller
{
    public function __construct(private readonly AuditAccess $access, private readonly AuditQueryService $logs) {}

    public function index(Request $request)
    {
        $this->access->viewAudit();
        $filters = $this->logs->filters($request);
        return view('audit.index', [
            'records' => $this->logs->page('audit', $filters),
            'stats' => $this->logs->stats('audit'), 'filters' => $filters,
            'filterOptions' => $this->logs->filterOptions('audit'),
        ]);
    }

    public function show($audit)
    {
        $this->access->viewAudit();
        $record = $this->logs->find('audit', AuditAccess::id($audit));
        return view('audit.show', compact('record'));
    }

    public function export(Request $request)
    {
        $this->access->exportAudit();
        return $this->logs->export('audit', $this->logs->filters($request));
    }
}
