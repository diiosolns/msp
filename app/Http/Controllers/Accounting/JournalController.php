<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\{AccountingRegisterService,JournalService,BankingAccess,BankingDateFilter,JournalWorkflowService,JournalWorkflowAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class JournalController extends Controller
{
    public function __construct(
        private readonly AccountingRegisterService $register,
        private readonly JournalService $service,
        private readonly BankingAccess $access,
        private readonly JournalWorkflowService $workflow,
        private readonly JournalWorkflowAccess $workflowAccess
    ) {}

    public function index(Request $request)
    {
        if (!$this->workflowAccess->owner((int)auth()->id())) $this->access->view('accounting.journals.view');
        $request->validate([
            'q'=>'nullable|string|max:150','status'=>'nullable|in:draft,pending_approval,approved,posted,rejected',
            'branch_id'=>'nullable|integer','assigned_to'=>'nullable|integer',
            'source_module'=>'nullable|in:manual,accounting','per_page'=>'nullable|in:10,25,50,100',
        ]);
        $dates=BankingDateFilter::resolve($request);
        $q=$this->register->base('journals');
        if($request->filled('q')) {
            $term=trim($request->query('q'));
            $q->where(fn($x)=>$x->where('journal_number','like','%'.$term.'%')->orWhere('description','like','%'.$term.'%'));
        }
        foreach(['status','assigned_to','source_module'] as $key) if($request->filled($key)) $q->where($key,$request->query($key));
        if($request->filled('branch_id')) {
            $this->access->assertBranch((int)$request->query('branch_id'));
            $q->where('branch_id',(int)$request->query('branch_id'));
        }
        if($dates['from']) $q->whereDate('posting_date','>=',$dates['from']);
        if($dates['to']) $q->whereDate('posting_date','<=',$dates['to']);
        $records=$q->orderByDesc('id')->paginate($this->access->pageSize())->withQueryString();
        $branches=$this->access->branches();
        $userTable=$this->workflowAccess->userTable();
        $users=DB::table($userTable.' as u')->join('tenant_users as m','m.user_id','=','u.id')
            ->where('m.tenant_id',$this->access->tenantId())->where('m.status','active')
            ->where('u.status','active')->distinct()
            ->orderBy('u.name')->get(['u.id','u.name']);
        $settings=$this->workflow->settings();
        $canManage=$this->workflowAccess->manager((int)auth()->id());
        $isOwner=$this->workflowAccess->owner((int)auth()->id());
        return view('accounting.journals.index',compact('records','dates','branches','users','settings','canManage','isOwner'));
    }

    public function show(int $journal)
    {
        $record=$this->register->find('journals',$journal);
        $lines=DB::table('acc_journal_lines as l')->leftJoin('acc_chart_of_accounts as a',function($j){
            $j->on('a.id','=','l.account_id')->on('a.tenant_id','=','l.tenant_id');
        })->where('l.tenant_id',$this->access->tenantId())->where('l.journal_entry_id',$record->id)
            ->select('l.*','a.account_code','a.account_name')->orderBy('l.id')->get();
        $userTable=$this->workflowAccess->userTable();
        $events=DB::table('acc_journal_events as e')->leftJoin($userTable.' as u','u.id','=','e.actor_id')
            ->where('e.tenant_id',$this->access->tenantId())->where('e.journal_entry_id',$journal)
            ->orderBy('e.id')->get(['e.*','u.name as actor_name']);
        $users=$this->workflowAccess->candidates((int)$record->branch_id);
        $userIds=array_values(array_filter(array_map('intval',[
            $record->created_by, $record->assigned_to, $record->posting_assignee_id,
            $record->approved_by, $record->posted_by,
        ])));
        $userNames=DB::table($userTable.' as u')
            ->join('tenant_users as m','m.user_id','=','u.id')
            ->where('m.tenant_id',$this->access->tenantId())
            ->whereIn('u.id',$userIds)->pluck('u.name','u.id');
        $canManage=$this->workflowAccess->manager((int)auth()->id());
        $settings=$this->workflow->settings();
        $isOwner=$this->workflowAccess->owner((int)auth()->id());
        return view('accounting.journals.show',compact('record','lines','events','users','userNames','canManage','settings','isOwner'));
    }

    public function create()
    {
        $this->workflowAccess->assertWriter(); $options=$this->register->options();
        $assigneesByBranch=[];
        foreach($options['branches'] as $b) $assigneesByBranch[$b['id']]=$this->workflowAccess->candidates((int)$b['id']);
        $isOwner=$this->workflowAccess->owner((int)auth()->id());
        return view('accounting.journals.form',compact('options','assigneesByBranch','isOwner'));
    }

    public function edit(int $journal)
    {
        $this->workflowAccess->assertWriter(); $record=$this->register->find('journals',$journal);
        abort_unless(in_array($record->status,['draft','rejected'],true) && $record->source_module==='manual',422,'Only manual drafts or rejected journals can be edited.');
        abort_unless((int)$record->created_by===(int)auth()->id() || $this->workflowAccess->manager((int)auth()->id()),403);
        $lines=DB::table('acc_journal_lines')->where('tenant_id',$this->access->tenantId())->where('journal_entry_id',$journal)->orderBy('id')->get();
        $options=$this->register->options(); $assigneesByBranch=[];
        foreach($options['branches'] as $b) $assigneesByBranch[$b['id']]=$this->workflowAccess->candidates((int)$b['id']);
        $isOwner=$this->workflowAccess->owner((int)auth()->id());
        return view('accounting.journals.form',compact('record','lines','options','assigneesByBranch','isOwner'));
    }

    public function store(Request $request)
    {
        $id=$this->service->create($request);
        return redirect()->route('accounting.journals.show',$id)->with('success','Draft created. Assign a checker and submit it for approval.');
    }
    public function update(Request $request,int $journal)
    {
        $this->workflow->updateDraft($journal,$request);
        return redirect()->route('accounting.journals.show',$journal)->with('success','Draft updated. No GL balances changed.');
    }
    public function adoptLegacy(Request $request,int $journal)
    {
        $this->workflow->adoptLegacy($journal,$request);
        return back()->with('success','Legacy draft adopted for workflow processing. Original historical creator remains unknown.');
    }
    public function submit(Request $request,int $journal)
    {
        $this->workflow->submit($journal,$request);
        return back()->with('success','Journal submitted to the assigned checker.');
    }
    public function reassign(Request $request,int $journal)
    {
        $this->workflow->reassign($journal,$request);
        return back()->with('success','Journal assignment updated and recorded in the audit trail.');
    }
    public function reject(Request $request,int $journal)
    {
        $this->workflow->reject($journal,$request);
        return back()->with('success','Journal returned to its maker for correction.');
    }
    public function approve(Request $request,int $journal)
    {
        $this->workflow->approve($journal,$request);
        return back()->with('success','Journal approved and ready for posting.');
    }
    public function post(Request $request,int $journal)
    {
        $this->workflow->post($journal,$request);
        return back()->with('success','Journal posted successfully. General Ledger balances updated.');
    }
    public function reverse(Request $request,int $journal)
    {
        $id=$this->service->prepareReversal($journal,$request);
        return redirect()->route('accounting.journals.show',$id)->with('success','Reversal draft prepared. Assign a checker and submit for approval.');
    }
    public function settings(Request $request)
    {
        $this->workflow->updateSettings($request);
        return redirect()->route('accounting.journals.index')->with('success','Journal workflow settings updated for future submissions.');
    }
}
