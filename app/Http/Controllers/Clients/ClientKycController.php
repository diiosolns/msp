<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Clients\ClientKycReview;
use App\Models\Clients\ClientProfile;
use App\Services\Clients\ClientKycWorkflowService;
use App\Support\TenantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ClientKycController extends Controller
{
    public function __construct(private readonly TenantAccess $access, private readonly ClientKycWorkflowService $workflow) {}

    private function clients(): \Illuminate\Database\Eloquent\Builder
    {
        $ids=$this->access->accessibleBranchIds();
        return ClientProfile::query()->where('tenant_id',$this->access->id())->whereIn('branch_id',$ids);
    }

    private function client(int $id): ClientProfile { return $this->clients()->findOrFail($id); }

    public function index(Request $request)
    {
        $this->access->manage('clients.kyc.view');
        $filters=$request->validate([
            'search'=>['nullable','string','max:150'],'kyc_status'=>['nullable',Rule::in(['pending','submitted','approved','verified','rejected','needs_review'])],
            'branch_id'=>['nullable','integer'],'assigned_to'=>['nullable','integer'],'review_type'=>['nullable',Rule::in(['initial','periodic','enhanced','event_driven'])],
        ]);
        $query=$this->clients()->with(['branch','clientContacts']);
        if ($request->filled('search')) { $term=$request->input('search'); $query->where(function($q)use($term){
            $q->where('client_number','like',"%{$term}%")->orWhere('first_name','like',"%{$term}%")
              ->orWhere('last_name','like',"%{$term}%")->orWhere('business_name','like',"%{$term}%"); }); }
        foreach (['kyc_status','branch_id'] as $key) if (!empty($filters[$key])) $query->where($key,$filters[$key]);
        if (!empty($filters['assigned_to'])) $query->where('kyc_assigned_to',$filters['assigned_to']);
        $records=$query->latest('id')->paginate(20)->withQueryString();
        return view('clients.kyc.index',compact('records')+['reviewers'=>$this->workflow->candidates()]);
    }

    public function show(int $kyc)
    {
        $this->access->manage('clients.kyc.view');
        $record=ClientKycReview::query()->where('tenant_id',$this->access->id())->findOrFail($kyc);
        $record->setRelation('client',$this->client((int)$record->client_id));
        return view('clients.kyc.show',compact('record'));
    }

    public function submit(Request $request,int $client)
    {
        $this->access->manage('clients.update',(int)$this->client($client)->branch_id);
        $data=$request->validate(['reviewer_id'=>['required','integer','min:1']]);
        $this->workflow->submit($client,(int)$data['reviewer_id']);
        return redirect()->route('clients.show',$client)->with('success','KYC submitted for review.');
    }

    public function reassign(Request $request,int $client)
    {
        // Authorise before validating, so a refused user learns nothing from validation messages.
        $this->access->manage('clients.kyc.verify',(int)$this->client($client)->branch_id);
        $data=$request->validate(['reviewer_id'=>['required','integer','min:1'],'reason'=>['required','string','min:10','max:2000'],
            'kyc_version'=>['required','integer','min:0']]);
        $this->workflow->reassign($client,(int)$data['reviewer_id'],$data['reason'],$data['kyc_version']);
        return redirect()->route('clients.show',$client)->with('success','KYC reviewer reassigned.');
    }

    public function decide(Request $request,int $client)
    {
        // Authorise before validating, so a refused user learns nothing from validation messages.
        $this->access->manage('clients.kyc.verify',(int)$this->client($client)->branch_id);
        $data=$request->validate([
            'decision'=>['required',Rule::in(['approved','rejected','needs_review'])],
            'review_type'=>['required',Rule::in(['initial','periodic','enhanced','event_driven'])],
            'risk_score'=>['nullable','numeric','between:0,100'],
            'findings'=>['required','string','min:10','max:20000'],
            'next_review_at'=>['nullable','date','after:today'],
            'override_reason'=>['nullable','string','max:2000'],
            // The version the reviewer saw; a different current version means the record changed (stale decision).
            'kyc_version'=>['required','integer','min:0'],
        ]);
        $id=$this->workflow->decide($client,$data);
        return redirect()->route('clients.kyc.show',$id)->with('success','KYC decision recorded and client status updated.');
    }

    public function verifyDocument(Request $request,int $client,int $document)
    {
        // Authorise before validating, so a refused user learns nothing from validation messages.
        $this->access->manage('clients.kyc.verify',(int)$this->client($client)->branch_id);
        $data=$request->validate(['decision'=>['required',Rule::in(['verified','rejected'])],
            'notes'=>['required','string','min:5','max:2000'],'kyc_version'=>['required','integer','min:0']]);
        $this->workflow->verifyDocument($client,$document,$data['decision'],$data['notes'],$data['kyc_version']);
        return redirect()->route('clients.show',$client)->with('success','Document verification recorded.');
    }
}
