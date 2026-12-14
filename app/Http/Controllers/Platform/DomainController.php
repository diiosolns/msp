<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformDomainService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DomainController extends Controller
{
    public function __construct(private readonly PlatformDomainService $service) {}
    private function id($id): int { abort_unless(ctype_digit((string)$id) && (int)$id > 0,404); return (int)$id; }
    public function index(Request $request)
    {
        $domains = $this->service->list($request->only('search','tenant_id','status'));
        return view('platform.domains.index',compact('domains'));
    }
    public function create(Request $request)
    {
        $domain = null;
        $tenants = DB::table('tenant_institutions')->orderBy('legal_name')->get(['id','legal_name']);
        return view('platform.domains.form',compact('domain','tenants'));
    }
    public function store(Request $request)
    {
        $id = $this->service->save($this->validated($request));
        return redirect()->route('platform.domains.show',$id)->with('success','Domain created.');
    }
    public function show($domain)
    {
        $domain = $this->service->find($this->id($domain));
        $tenant = DB::table('tenant_institutions')->where('id',$domain->tenant_id)->first();
        $sharedWith = $this->service->sharedWith($domain);
        return view('platform.domains.show',compact('domain','tenant','sharedWith'));
    }
    public function edit($domain)
    {
        $domain = $this->service->find($this->id($domain));
        $tenants = DB::table('tenant_institutions')->orderBy('legal_name')->get(['id','legal_name']);
        return view('platform.domains.form',compact('domain','tenants'));
    }
    public function update(Request $request,$domain)
    {
        $id = $this->id($domain);
        $this->service->save($this->validated($request),$id);
        return redirect()->route('platform.domains.show',$id)->with('success','Domain updated.');
    }
    public function destroy($domain)
    {
        $this->service->destroy($this->id($domain));
        return redirect()->route('platform.domains.index')->with('success','Domain removed.');
    }
    public function verify($domain)
    {
        $this->service->markVerified($this->id($domain));
        return back()->with('success','Domain manually marked verified.');
    }
    private function validated(Request $request): array
    {
        return $request->validate(['tenant_id'=>'required|integer|exists:tenant_institutions,id',
            'domain'=>'required|string|max:253','is_primary'=>'sometimes|boolean']);
    }
}
