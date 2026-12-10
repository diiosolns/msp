<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Services\Branches\BranchAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class BranchAssignmentController extends Controller
{
    public function __construct(private readonly BranchAssignmentService $service) {}

    public function index(Request $request): View
    {
        $this->service->authorizeView();
        return view('branches.assignments.index', array_merge($this->service->list($request), [
            'branches'=>$this->service->branches(),
            'users'=>$this->service->users(),
            'canManage'=>$this->service->canManage(),
        ]));
    }

    public function show(int $assignment): View
    {
        $this->service->authorizeView();
        return view('branches.assignments.show', [
            'assignment'=>$this->service->find($assignment),
            'canManage'=>$this->service->canManage(),
        ]);
    }

    public function create(): View
    {
        $this->service->authorizeWrite();
        return view('branches.assignments.create', [
            'branches'=>$this->service->branches()->where('status','active'),
            'users'=>$this->service->users(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->authorizeWrite();
        $data = $request->validate([
            'user_id'=>['required','integer','min:1'],
            'branch_id'=>['required','integer','min:1'],
            'is_primary'=>['nullable','boolean'],
        ]);
        $assignment = $this->service->assign($data);
        return redirect()->route('branches.assignments.show',$assignment->id)
            ->with('success','User assigned to branch successfully.');
    }

    public function edit(int $assignment): View
    {
        $this->service->authorizeWrite();
        return view('branches.assignments.edit', ['assignment'=>$this->service->find($assignment)]);
    }

    public function update(Request $request, int $assignment): RedirectResponse
    {
        $this->service->authorizeWrite();
        $data = $request->validate(['is_primary'=>['required','boolean']]);
        $this->service->updatePrimary($this->service->find($assignment),(bool)$data['is_primary']);
        return redirect()->route('branches.assignments.show',$assignment)
            ->with('success','Primary branch assignment updated.');
    }

    public function destroy(int $assignment): RedirectResponse
    {
        $this->service->authorizeWrite();
        $this->service->end($this->service->find($assignment));
        return redirect()->route('branches.assignments.index')
            ->with('success','Branch assignment ended. Historical record retained.');
    }
}
