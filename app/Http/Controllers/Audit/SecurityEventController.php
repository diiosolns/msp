<?php
namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Services\Audit\{AuditAccess,AuditQueryService};
use Illuminate\Http\Request;

final class SecurityEventController extends Controller
{
    public function __construct(private readonly AuditAccess $access, private readonly AuditQueryService $logs) {}

    public function index(Request $request)
    {
        $this->access->viewSecurity();
        $filters = $this->logs->filters($request);
        return view('audit.security.index', [
            'records' => $this->logs->page('security', $filters),
            'stats' => $this->logs->stats('security'), 'filters' => $filters,
            'filterOptions' => $this->logs->filterOptions('security'),
        ]);
    }

    public function show($security)
    {
        $this->access->viewSecurity();
        $record = $this->logs->find('security', AuditAccess::id($security));
        return view('audit.security.show', compact('record'));
    }

    public function export(Request $request)
    {
        $this->access->exportSecurity();
        return $this->logs->export('security', $this->logs->filters($request));
    }
}
