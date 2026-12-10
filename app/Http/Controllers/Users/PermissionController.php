<?php
namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Services\Access\AccessManagementService as Access;
use Illuminate\Http\Request;
use App\Models\Access\SysPermission;

final class PermissionController extends Controller
{
    public function __construct(private readonly Access $access) {}
    public function index(Request $request) {
        $this->access->viewPermissions();
        $f=$request->validate(['q'=>'nullable|string|max:120','module'=>'nullable|string|max:255','per_page'=>'nullable|in:10,25,50,100']);
        $permissions=SysPermission::query()->withCount('sysRolePermissions')
            ->when($f['q']??null,fn($q,$s)=>$q->where(fn($x)=>$x->where('code','like',"%{$s}%")->orWhere('description','like',"%{$s}%")))
            ->when($f['module']??null,fn($q,$s)=>$q->where('module',$s))
            ->orderBy('module')->orderBy('code')->paginate((int)($f['per_page']??25))->withQueryString();
        return view('access.permissions.index',['permissions'=>$permissions,'modules'=>SysPermission::query()->distinct()->orderBy('module')->pluck('module')]);
    }
    public function show(int $permission) {
        $this->access->viewPermissions(); $item=$this->access->permission($permission);
        $roles=\App\Models\Access\SysRole::query()->where('tenant_id',$this->access->tenantId())
            ->whereHas('sysRolePermissions',fn($q)=>$q->where('permission_id',$item->id))->orderBy('name')->get();
        return view('access.permissions.show',['permission'=>$item,'roles'=>$roles]);
    }
}
