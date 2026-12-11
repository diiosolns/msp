<?php
namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Services\Access\AccessManagementService as Access;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RoleController extends Controller
{
    public function __construct(private readonly Access $access) {}
    public function index(Request $request) { $this->access->viewRoles(); return view('access.roles.index',['roles'=>$this->access->roleList($request),'canCreate'=>$this->access->canCreateRoles() && $this->access->canAssignPermissionsToRoles(),'canManage'=>$this->access->canManage() && $this->access->canAssignPermissionsToRoles()]); }
    public function show(int $role) {
        $this->access->viewRoles(); $item=$this->access->role($role);
        return view('access.roles.show',['role'=>$item,'permissionIds'=>$item->sysRolePermissions()->pluck('permission_id')->all(),
            'permissions'=>$this->access->permissions(),'canManage'=>$this->access->canManage() && $this->access->canAssignPermissionsToRoles()]);
    }
    public function create() { $this->access->manageRoles(); return view('access.roles.form',['role'=>null,'permissions'=>$this->access->permissions(),'permissionIds'=>[]]); }
    public function store(Request $request) { $role=$this->access->saveRole($this->validated($request)); return redirect()->route('roles.show',$role->id)->with('success','Role created successfully.'); }
    public function edit(int $role) {
        $item=$this->access->role($role); $this->access->manageRoles($item); abort_if($item->is_system,403,'System roles are protected.');
        return view('access.roles.form',['role'=>$item,'permissions'=>$this->access->permissions(),
            'permissionIds'=>$item->sysRolePermissions()->pluck('permission_id')->all()]);
    }
    public function update(Request $request,int $role) {
        $item=$this->access->saveRole($this->validated($request),$this->access->role($role));
        return redirect()->route('roles.show',$item->id)->with('success','Role and permissions updated.');
    }
    private function validated(Request $request): array {
        return $request->validate([
            'name'=>['required','string','max:255'], 'description'=>['nullable','string','max:5000'],
            'scope'=>['required',Rule::in(['tenant','branch'])],
            'permission_ids'=>['sometimes','array'], 'permission_ids.*'=>['integer','distinct','exists:sys_permissions,id'],
        ]);
    }
}
