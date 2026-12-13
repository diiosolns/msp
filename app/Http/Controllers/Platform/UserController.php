<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformUserService;
use App\Services\Platform\PlatformUserMembershipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct(private readonly PlatformUserService $users, private readonly PlatformUserMembershipService $memberships) {}

    private function id(string|int $value): int
    {
        abort_unless(ctype_digit((string)$value) && (int)$value > 0,404);
        return (int)$value;
    }

    public function index(Request $request)
    {
        $filters=$request->validate(['search'=>'nullable|string|max:120','status'=>['nullable',Rule::in(['active','inactive','suspended','pending'])],'admin'=>['nullable',Rule::in(['0','1'])]]);
        return view('platform.users.index',['users'=>$this->users->list($filters),'filters'=>$filters]);
    }

    public function create()
    {
        return view('platform.users.form',['user'=>null]);
    }

    public function store(Request $request)
    {
        $data=$this->validated($request);
        $id=$this->users->create($data,(int)$request->user()->getAuthIdentifier());
        return redirect()->route('platform.users.show',$id)->with('success','Platform user created successfully.');
    }

    public function show(string|int $user)
    {
        $id=$this->id($user);
        return view('platform.users.show',[
            'user'=>$this->users->get($id),
            'memberships'=>$this->memberships->memberships($id),
            // Phase 9F: the institution roles held in each membership (Access column).
            'membershipRoles'=>DB::table('sys_user_roles as ur')->join('sys_roles as r',fn($j)=>$j->on('r.id','=','ur.role_id')->on('r.tenant_id','=','ur.tenant_id'))
                ->where('ur.user_id',$id)->orderBy('r.name')->get(['ur.tenant_id','r.name'])->groupBy('tenant_id')
                ->map(fn($rows)=>$rows->pluck('name')->unique()->values()->all()),
            'assignments'=>$this->memberships->assignments($id),
            'tenants'=>$this->memberships->tenants(),
            'branches'=>$this->memberships->branchesForUser($id),
            'platformRoles'=>app(\App\Services\Access\PlatformPermissionResolver::class)->roles($id),
            'platformRoleNames'=>array_keys(\App\Services\Access\PlatformPermissionResolver::definitions()),
        ]);
    }

    /** Decision D-5: assign one platform role (rules in PlatformPermissionResolver::change). */
    public function assignPlatformRole(Request $request,string|int $user)
    {
        return $this->changePlatformRole($request,$user,true);
    }

    public function revokePlatformRole(Request $request,string|int $user)
    {
        return $this->changePlatformRole($request,$user,false);
    }

    private function changePlatformRole(Request $request,string|int $user,bool $grant)
    {
        $id=$this->id($user);
        $this->users->get($id);
        $data=$request->validate(['role'=>['required','string',Rule::in(array_keys(\App\Services\Access\PlatformPermissionResolver::definitions()))]]);
        $changed=app(\App\Services\Access\PlatformPermissionResolver::class)->change((int)$request->user()->getAuthIdentifier(),$id,$data['role'],$grant);
        return redirect()->route('platform.users.show',$id)->with('success',$changed ? ($grant ? 'Platform role assigned.' : 'Platform role removed.') : 'No change.');
    }

    public function edit(string|int $user)
    {
        return view('platform.users.form',['user'=>$this->users->get($this->id($user))]);
    }

    public function update(Request $request,string|int $user)
    {
        $id=$this->id($user);
        $this->users->get($id);
        $data=$this->validated($request,$id);
        $this->users->update($id,$data,(int)$request->user()->getAuthIdentifier());
        return redirect()->route('platform.users.show',$id)->with('success','User updated successfully.');
    }

    public function destroy(Request $request,string|int $user)
    {
        $this->users->delete($this->id($user),(int)$request->user()->getAuthIdentifier());
        return redirect()->route('platform.users.index')->with('success','User deleted.');
    }

    public function verifyEmail(Request $request,string|int $user)
    {
        $id=$this->id($user);
        $this->users->verifyEmail($id,(int)$request->user()->getAuthIdentifier());
        return back()->with('success','Email marked as verified by platform administrator.');
    }

    public function addMembership(Request $request,string|int $user)
    {
        $id=$this->id($user);
        $data=$request->validate([
            'tenant_id'=>['required','integer','exists:tenant_institutions,id'],
            'employee_number'=>'nullable|string|max:255','job_title'=>'nullable|string|max:255',
            'status'=>['required',Rule::in(['active','inactive','suspended','pending'])],
            'joined_at'=>'nullable|date','left_at'=>'nullable|date|after_or_equal:joined_at',
            'is_owner'=>'nullable|boolean',
        ]);
        $this->memberships->add($id,$data,(int)$request->user()->getAuthIdentifier());
        return back()->with('success','Institution membership added.');
    }

    public function updateMembership(Request $request,string|int $user,string|int $membership)
    {
        $id=$this->id($user);
        $data=$request->validate([
            'employee_number'=>'nullable|string|max:255','job_title'=>'nullable|string|max:255',
            'status'=>['required',Rule::in(['active','inactive','suspended','pending'])],
            'joined_at'=>'nullable|date','left_at'=>'nullable|date|after_or_equal:joined_at',
            'is_owner'=>'nullable|boolean',
        ]);
        $this->memberships->update($id,$this->id($membership),$data,(int)$request->user()->getAuthIdentifier());
        return back()->with('success','Institution membership updated.');
    }

    public function addBranch(Request $request,string|int $user)
    {
        $id=$this->id($user);
        $data=$request->validate([
            'tenant_id'=>['required','integer','exists:tenant_institutions,id'],
            'branch_id'=>['required','integer','exists:branch_offices,id'],
            'is_primary'=>'nullable|boolean',
        ]);
        $this->memberships->assignBranch($id,$data,(int)$request->user()->getAuthIdentifier());
        return back()->with('success','Branch assignment created.');
    }

    public function endBranch(Request $request,string|int $user,string|int $assignment)
    {
        $this->memberships->endBranch($this->id($user),$this->id($assignment),(int)$request->user()->getAuthIdentifier());
        return back()->with('success','Branch assignment ended.');
    }

    private function validated(Request $request,?int $id=null): array
    {
        return $request->validate([
            'name'=>'required|string|max:255',
            'email'=>['required','email','max:255',Rule::unique('sys_users','email')->ignore($id)],
            'phone'=>'nullable|string|max:255',
            'password'=>[$id?'nullable':'required','string','min:12','confirmed'],
            'status'=>['required',Rule::in(['active','inactive','suspended','pending'])],
            'is_platform_admin'=>'nullable|boolean',
        ]);
    }
}
