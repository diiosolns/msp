<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Clients\ClientContact;
use App\Models\Clients\ClientProfile;
use App\Services\Clients\ClientService;
use App\Support\TenantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NextOfKinController extends Controller
{
    public function __construct(private readonly TenantAccess $access,private readonly ClientService $service) {}

    private function client(int $id): ClientProfile
    {
        $tenant=$this->access->id();
        $ids=$this->access->accessibleBranchIds();
        return ClientProfile::query()->where('tenant_id',$tenant)->whereIn('branch_id',$ids)->findOrFail($id);
    }

    private function validated(Request $request): array
    {
        \App\Support\FormOptions::resolveOther($request, 'relationship');
        return $request->validate(['full_name'=>['required','string','max:255'],
            'relationship'=>['required','string','max:255'],'phone'=>['required','string','max:255'],
            'email'=>['nullable','email','max:255'],'address'=>['nullable','string','max:5000']]);
    }

    public function store(Request $request,int $client)
    {
        $this->access->manage('clients.update');
        $record=$this->client($client); $data=$this->validated($request);
        $this->access->manage('clients.update', $record->branch_id === null ? null : (int) $record->branch_id);
        $existing=$record->clientContacts()->where('is_emergency',true)->get()->map(fn($c)=>[
            'id'=>$c->id,'full_name'=>$c->full_name,'relationship'=>$c->relationship,'phone'=>$c->phone,
            'email'=>$c->email,'address'=>$c->address])->all();
        $this->service->update($record,[],array_merge($existing,[$data]));
        return redirect()->route('clients.show',$client)->with('success','Next of kin added.');
    }

    public function update(Request $request,int $client,int $contact)
    {
        $this->access->manage('clients.update');
        $record=$this->client($client); $data=$this->validated($request);
        $this->access->manage('clients.update', $record->branch_id === null ? null : (int) $record->branch_id);
        $items=$record->clientContacts()->where('is_emergency',true)->get()->map(function($c)use($contact,$data){
            return ['id'=>$c->id]+((int)$c->id===(int)$contact?$data:[
                'full_name'=>$c->full_name,'relationship'=>$c->relationship,'phone'=>$c->phone,
                'email'=>$c->email,'address'=>$c->address]);
        })->all();
        abort_unless(collect($items)->contains('id',$contact),404);
        $this->service->update($record,[],$items);
        return redirect()->route('clients.show',$client)->with('success','Next of kin updated.');
    }
}
