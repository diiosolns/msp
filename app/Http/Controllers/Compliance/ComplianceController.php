<?php
namespace App\Http\Controllers\Compliance;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditAccess;
use App\Services\Compliance\ComplianceService;

final class ComplianceController extends Controller
{
    public function __construct(private readonly AuditAccess $access, private readonly ComplianceService $compliance) {}

    public function index()
    {
        $this->access->viewCompliance();
        return view('compliance.index', ['indicators' => $this->compliance->indicators()]);
    }

    public function show(string $id)
    {
        $this->access->viewCompliance();
        return view('compliance.show', $this->compliance->evidence($id));
    }
}
