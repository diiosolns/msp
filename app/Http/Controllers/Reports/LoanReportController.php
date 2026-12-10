<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

/** Legacy controller retained for compatibility; reporting is centralized in ReportController. */
final class LoanReportController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('reports.portfolio.index', $request->only(['branch_id', 'from', 'to', 'search']));
    }

    public function arrears(Request $request): RedirectResponse
    {
        return redirect()->route('reports.arrears.index', $request->only(['branch_id', 'from', 'to', 'search']));
    }
}
