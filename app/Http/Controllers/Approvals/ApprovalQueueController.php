<?php

declare(strict_types=1);

namespace App\Http\Controllers\Approvals;

use App\Http\Controllers\Controller;
use App\Services\Approvals\ApprovalQueueService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Institution/branch approval workbench; loan approvals are the configured workflow. */
final class ApprovalQueueController extends Controller
{
    public function __construct(private readonly ApprovalQueueService $queue) {}

    /**
     * Route parameters arrive as strings. Validate before passing an ID to the
     * strictly typed ApprovalQueueService. Reject zero, negatives and overflow.
     */
    private function applicationId(string $application): int
    {
        abort_unless(ctype_digit($application), 404, 'Invalid application ID.');

        $id = filter_var($application, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        abort_unless($id !== false, 404, 'Invalid application ID.');

        return $id;
    }

    private function filters(Request $request, bool $history = false): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in($history ? ['approved', 'rejected', 'returned'] : ['submitted', 'under_review'])],
            'mine' => ['nullable', Rule::in(['0', '1'])],
        ]);
    }

    private function baseData(): array
    {
        $this->queue->assertQueueAccess();
        $branches = array_values(array_filter($this->queue->branches(),
            fn ($b): bool => $this->queue->canSee((int) $b->id)));
        $canExport = false;
        foreach ($branches as $branch) {
            if ($this->queue->can((int) $branch->id, 'approvals.export')) { $canExport = true; break; }
        }
        return [
            'canExport' => $canExport,
            'branches' => $branches,
            'requiredLevels' => $this->queue->requiredLevels(),
            'ownerScope' => $this->queue->isOwner(),
        ];
    }

    public function index(Request $request): View
    {
        $data = $this->baseData();
        $filters = $this->filters($request);
        $query = $this->queue->applyFilters($this->queue->queueQuery(), $filters);
        $records = $query->orderBy('a.submitted_at')->orderBy('a.id')->paginate(20)->withQueryString();
        $actionable = 0;
        $records->getCollection()->transform(function ($row) use (&$actionable) {
            $row->eligibility = $this->queue->eligibility($row);
            if ($row->eligibility['allowed']) $actionable++;
            return $row;
        });
        $data += [
            'records' => $records,
            'filters' => $filters,
            'actionableOnPage' => $actionable,
            'pendingCount' => (clone $this->queue->queueQuery())->count(),
            'historyCount' => (clone $this->queue->historyQuery())->count(),
        ];
        //dd($data);
        return view('approvals.index', $data);
    }

    public function myQueue(Request $request): View
    {
        $data = $this->baseData();
        $filters = $this->filters($request);
        // Fetch candidate records within the selected branch scope, then retain only
        // truly actionable records before pagination; never trust a browser-side filter.
        $query = $this->queue->applyFilters($this->queue->queueQuery(), $filters)
            ->orderBy('a.submitted_at')->orderBy('a.id');
        $perPage = 20;
        $page = max(1, (int) $request->integer('page', 1));
        $matched = 0;
        $pageRows = [];
        foreach ($query->cursor() as $row) {
            $row->eligibility = $this->queue->eligibility($row);
            if (!$row->eligibility['allowed']) continue;
            if ($matched >= ($page - 1) * $perPage && count($pageRows) < $perPage) {
                $pageRows[] = $row;
            }
            $matched++;
        }
        $records = new \Illuminate\Pagination\LengthAwarePaginator(
            collect($pageRows), $matched, $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        return view('approvals.mine', $data + ['records' => $records, 'filters' => $filters]);
    }

    /**
     * Display a loan application. Also recover safely from an older or duplicate
     * unconstrained route that incorrectly dispatches /approvals/mine, /history,
     * or /export to show(). Remove the duplicate route when you find it.
     */
    public function show(string $application): View|StreamedResponse
    {
        // This is a compatibility safeguard, not a replacement for correct routes.
        // Each delegated action enforces its normal permissions and branch scope.
        if ($application === 'mine') {
            return $this->myQueue(request());
        }
        if ($application === 'history') {
            return $this->history(request());
        }
        if ($application === 'export') {
            return $this->export(request());
        }

        $applicationId = $this->applicationId($application);
        $data = $this->baseData();
        $record = $this->queue->application($applicationId);

        return view('approvals.show', $data + [
            'record' => $record,
            'decisions' => $this->queue->decisions($applicationId),
            'eligibility' => $this->queue->eligibility($record),
            'decisionToken' => $this->queue->decisionToken($record),
        ]);
    }

    public function decide(Request $request, string $application): RedirectResponse
    {
        $this->queue->assertQueueAccess();
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'returned'])],
            'approved_amount' => ['required_if:decision,approved', 'nullable', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
            'notes' => ['required_if:decision,rejected,returned', 'nullable', 'string', 'max:2000'],
            'decision_token' => ['required', 'string', 'size:64'],
        ]);
        $applicationId = $this->applicationId($application);
        $this->queue->decide($applicationId, $data);
        return redirect()->route('approvals.show', $applicationId)
            ->with('success', 'Approval decision recorded successfully.');
    }

    public function history(Request $request): View
    {
        $data = $this->baseData();
        $filters = $this->filters($request, true);
        $query = $this->queue->applyFilters($this->queue->historyQuery(), $filters, true);
        if (($filters['mine'] ?? '0') === '1') $query->where('d.approver_user_id', $this->queue->userId());
        return view('approvals.history', $data + [
            'records' => $query->orderByDesc('d.decided_at')->orderByDesc('d.id')->paginate(20)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->queue->assertQueueAccess();
        $filters = $this->filters($request, true);
        // Viewing a queue does NOT grant export rights. Owner is still subject to the
        // explicit export permission policy for this sensitive register.
        $allowedBranches = [];
        foreach ($this->queue->visibleBranchIds() as $branchId) {
            if (!$this->queue->can($branchId, 'approvals.export')) continue;
            $allowedBranches[] = $branchId;
        }
        abort_unless($allowedBranches !== [], 403, 'Approval export permission required.');
        if (!empty($filters['branch_id'])) {
            abort_unless(in_array((int) $filters['branch_id'], $allowedBranches, true), 403);
        }
        $query = $this->queue->applyFilters($this->queue->historyQuery(), $filters, true)
            ->whereIn('a.branch_id', $allowedBranches);
        if (($filters['mine'] ?? '0') === '1') $query->where('d.approver_user_id', $this->queue->userId());
        $filename = 'approval-decisions-' . now()->format('Ymd-His') . '.csv';
        return response()->streamDownload(static function () use ($query): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) return;
            fputcsv($stream, ['Application', 'Branch', 'Decision', 'Level', 'Requested amount', 'Approved amount', 'Currency', 'Approver ID', 'Decided at']);
            foreach ($query->orderBy('d.id')->cursor() as $r) {
                fputcsv($stream, array_map(static function ($value): string {
                    $cell = (string) ($value ?? '');
                    return preg_match('/^[\s]*[=+@\-\t\r]/u', $cell) ? "'" . $cell : $cell;
                }, [$r->application_number, $r->branch_name, $r->decision, $r->approval_level,
                    $r->requested_amount, $r->approved_amount, $r->currency_code,
                    $r->approver_user_id, $r->decided_at]));
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
