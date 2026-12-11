<?php
namespace App\Http\Controllers\Accounting\Concerns;

use App\Http\Controllers\Controller;
use App\Services\Accounting\{AccountingRegisterService,AccountingMasterDataService,BankingAccess};
use Illuminate\Http\Request;

abstract class AccountingCrudController extends Controller
{
    protected string $module;
    public function __construct(protected AccountingRegisterService $register,protected AccountingMasterDataService $writer,protected BankingAccess $access) {}
    public function index(Request $request)
    {
        $data=$this->register->list($request,$this->module);
        $data['branches']=(!empty($data['spec']['branch']) || !empty($data['spec']['branch_nullable'])) ? $this->access->branches() : collect();
        return view('accounting.'.$this->module.'.index',$data);
    }
    public function show(int $id)
    {
        $record=$this->register->find($this->module,$id);$spec=$this->register->schema($this->module);
        return view('accounting.'.$this->module.'.show',compact('record','spec'));
    }
    public function create()
    {
        $this->access->update(BankingAccess::code($this->module,'create'));$spec=$this->register->schema($this->module);abort_unless(!empty($spec['write']),405);
        $options=$this->register->options();$record=null;
        return view('accounting.'.$this->module.'.form',compact('record','spec','options'));
    }
    public function store(Request $request)
    {
        $record=$this->writer->save($request,$this->module);
        return redirect()->route($this->register->schema($this->module)['route'].'.show',$record->id)->with('success','Record created successfully.');
    }
    public function edit(int $id)
    {
        $this->access->update(BankingAccess::code($this->module,'update'));$record=$this->register->find($this->module,$id);
        $spec=$this->register->schema($this->module);$options=$this->register->options();
        return view('accounting.'.$this->module.'.form',compact('record','spec','options'));
    }
    public function update(Request $request,int $id)
    {
        $record=$this->writer->save($request,$this->module,$id);
        return redirect()->route($this->register->schema($this->module)['route'].'.show',$record->id)->with('success','Record updated successfully.');
    }
}
