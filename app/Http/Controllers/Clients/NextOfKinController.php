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
        $tenant=$this->access->id(); $user=auth()->id();
        $membership=DB::table('tenant_users')->where('tenant_id',$tenant)->where('user_id',$user)->where('status','active')->first();
        abort_unless($membership,403);
        $q=ClientProfile::query()->where('tenant_id',$tenant);
        $isAdmin=DB::table('sys_user_roles as ur')->join('sys_roles as r',function($join){
            $join->on('r.id','=','ur.role_id')->on('r.tenant_id','=','ur.tenant_id');
        })->where('ur.tenant_id',$tenant)->where('ur.user_id',$user)
          ->where('r.name','tenant_admin')->where('r.scope','tenant')->exists();
        if (!$membership->is_owner && !$isAdmin) {
            $ids=DB::table('branch_user_assignments')->where('tenant_id',$tenant)->where('user_id',$user)->whereNull('ended_at')->pluck('branch_id');
            $managed=DB::table('branch_offices')->where('tenant_id',$tenant)->where('manager_user_id',$user)->pluck('id');
            $q->whereIn('branch_id',$ids->merge($managed)->unique()->all());
        }
        return $q->findOrFail($id);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['full_name'=>['required','string','max:255'],
            'relationship'=>['required','string','max:255'],'phone'=>['required','string','max:255'],
            'email'=>['nullable','email','max:255'],'address'=>['nullable','string','max:5000']]);
    }

    public function store(Request $request,int $client)
    {
        $this->access->manage('clients.update');
        $record=$this->client($client); $data=$this->validated($request);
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
