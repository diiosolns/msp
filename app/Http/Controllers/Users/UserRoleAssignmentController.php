<?php
namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Services\Access\AccessManagementService as Access;
use Illuminate\Http\Request;

final class UserRoleAssignmentController extends Controller
{
    public function __construct(private readonly Access $access) {}
    public function index(Request $request) {
        $this->access->viewRoleAssignments();
        return view('access.assignments.index',['assignments'=>$this->access->roleAssignments($request),
            'users'=>$this->access->users(),'roles'=>$this->access->roles(),'branches'=>$this->access->branches(),
            'canManage'=>$this->access->canAssignRoles()]);
    }
    public function store(Request $request) {
        $data=$request->validate(['user_id'=>'required|integer','role_id'=>'required|integer','branch_id'=>'nullable|integer']);
        $this->access->assignRole($data);
        return back()->with('success','Role assigned successfully.');
    }
    public function destroy(int $assignment) {
        $this->access->revokeRole($this->access->userRole($assignment));
        return back()->with('success','Role assignment revoked.');
    }
}
