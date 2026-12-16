<?php
namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Access\AccessManagementService as Access;
use Illuminate\Http\Request;

final class ApprovalLimitController extends Controller
{
    public function __construct(private readonly Access $access) {}
    public function index(Request $request) {
        $this->access->viewLimits();
        return view('settings.approval-limits.index',['limits'=>$this->access->limitList($request),
            'canManage'=>$this->access->canManageLimits()]);
    }
    public function show(int $approval_limit) {
        $this->access->viewLimits();
        return view('settings.approval-limits.show',['limit'=>$this->access->limit($approval_limit),
            'canManage'=>$this->access->canManageLimits()]);
    }
    public function create() {
        $this->access->manageLimits();
        return view('settings.approval-limits.form',['limit'=>null,'roles'=>$this->access->roles(),'users'=>$this->access->users()]);
    }
    public function store(Request $request) {
        $limit=$this->access->saveLimit($this->validated($request));
        return redirect()->route('settings.approval-limits.show',$limit->id)->with('success','Approval limit created.');
    }
    public function edit(int $approval_limit) {
        $this->access->manageLimits();
        return view('settings.approval-limits.form',['limit'=>$this->access->limit($approval_limit),
            'roles'=>$this->access->roles(),'users'=>$this->access->users()]);
    }
    public function update(Request $request,int $approval_limit) {
        $limit=$this->access->saveLimit($this->validated($request),$this->access->limit($approval_limit));
        return redirect()->route('settings.approval-limits.show',$limit->id)->with('success','Approval limit updated.');
    }
    public function destroy(int $approval_limit) {
        $this->access->deleteLimit($this->access->limit($approval_limit));
        return redirect()->route('settings.approval-limits.index')->with('success','Approval limit deleted.');
    }
    private function validated(Request $request): array {
        // Only types the approval-limit resolver checks are offered; a stored older type stays valid when edited.
        $id = (int) $request->route('approval_limit');
        $current = $id ? \Illuminate\Support\Facades\DB::table('sys_approval_limits')->where('id', $id)->first(['transaction_type', 'currency_code']) : null;
        return $request->validate([
            'role_id'=>'nullable|integer','user_id'=>'nullable|integer',
            'transaction_type'=>['required','string','max:255',\App\Support\FormOptions::rule(\App\Support\FormOptions::approvalTransactionTypes(), $current?->transaction_type)],
            'currency_code'=>['required','alpha','size:3',\App\Support\FormOptions::currencyRule($current?->currency_code, app(\App\Support\TenantAccess::class)->id())],
            'maximum_amount'=>'required|numeric|min:0|max:9999999999999999.9999', 'active'=>'sometimes|boolean',
        ]);
    }
}
