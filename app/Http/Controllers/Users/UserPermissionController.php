<?php
namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Services\Access\AccessManagementService as Access;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class UserPermissionController extends Controller
{
    public function __construct(private readonly Access $access) {}
    public function index(Request $request) {
        $this->access->viewGrants();
        return view('access.grants.index',['grants'=>$this->access->directGrants($request),
            'users'=>$this->access->users(),'permissions'=>$this->access->permissions(),
            'branches'=>$this->access->branches(),'canManage'=>$this->access->canGrantPermissions()]);
    }
    public function store(Request $request) {
        $data=$request->validate(['user_id'=>'required|integer','permission_id'=>'required|integer',
            'branch_id'=>'nullable|integer','effect'=>['required',Rule::in(['allow','deny'])]]);
        $this->access->assignPermission($data);
        return back()->with('success','Direct permission rule saved.');
    }
    public function destroy(int $grant) {
        $this->access->revokePermission($this->access->userPermission($grant));
        return back()->with('success','Direct permission rule revoked.');
    }
}
