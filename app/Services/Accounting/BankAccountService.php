<?php
namespace App\Services\Accounting;

use App\Models\Accounting\AccBankAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BankAccountService
{
    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive', 'suspended' => 'Suspended', 'closed' => 'Closed'];
    /** Fields that cannot change once reconciliations or settlements reference the account. */
    private const LOCKED_AFTER_ACTIVITY = ['branch_id' => 'branch', 'currency_code' => 'currency', 'gl_account_id' => 'GL account'];

    public function __construct(private readonly BankingAccess $access) {}
    public function query(Request $request)
    {
        $this->access->view('accounting.bank_accounts.view');
        $q=$this->access->scope(AccBankAccount::query())->with(['branch:id,name','glAccount:id,account_code,account_name']);
        if($request->filled('q')){
            $term=trim((string)$request->query('q'));
            $q->where(fn($x)=>$x->where('account_name','like',"%{$term}%")
                ->orWhere('bank_name','like',"%{$term}%"));
        }
        if($request->filled('status')) $q->where('status',$request->query('status'));
        if($request->filled('branch_id')) $q->where('branch_id',(int)$request->query('branch_id'));
        return BankingDateFilter::apply($q,'created_at',BankingDateFilter::resolve($request));
    }
    public function find(int $id): AccBankAccount
    { $this->access->view('accounting.bank_accounts.view');return $this->access->scope(AccBankAccount::query())->with(['branch','glAccount'])->findOrFail($id); }

    /** Form options: branches the user may manage, eligible GL accounts and active currencies. */
    public function options(?AccBankAccount $record=null): array
    {
        abort_unless($this->access->can('accounting.bank_accounts.create') || $this->access->can('accounting.bank_accounts.update'),403);
        $tenant=$this->access->tenantId();
        return [
            'branches'=>$this->access->branches(),
            'glAccounts'=>$this->eligibleGl($tenant,$record?->id)->orderBy('account_code')
                ->get(['id','account_code','account_name','currency_code']),
            'currencies'=>$this->currencies(),
            'defaultCurrency'=>(string)DB::table('tenant_institutions')->where('id',$tenant)->value('currency_code'),
            'statuses'=>self::STATUSES,
            'locked'=>$record ? $this->hasActivity($record->id) : false,
        ];
    }

    /**
     * Active, postable asset accounts not already backing another bank account or a cashbox: each bank account
     * gets its own ledger account so it can be reconciled on its own.
     */
    private function eligibleGl(int $tenant, ?int $ignoreBankAccountId=null)
    {
        return DB::table('acc_chart_of_accounts as gl')->where('gl.tenant_id',$tenant)->where('gl.status','active')
            ->where('gl.account_type','asset')->where('gl.is_control_account',false)
            ->whereNotExists(fn($q)=>$q->select(DB::raw(1))->from('acc_bank_accounts as b')->whereColumn('b.gl_account_id','gl.id')
                ->where('b.tenant_id',$tenant)->when($ignoreBankAccountId,fn($w)=>$w->where('b.id','!=',$ignoreBankAccountId)))
            ->whereNotExists(fn($q)=>$q->select(DB::raw(1))->from('acc_cashboxes as c')->whereColumn('c.gl_account_id','gl.id')->where('c.tenant_id',$tenant));
    }
    /**
     * Active platform currencies; when the platform list is empty, the institution's base currency and the
     * currencies its chart of accounts already uses, so registration never dead-ends on reference data.
     */
    private function currencies()
    {
        $active=DB::table('sys_currencies')->where('active',true)->orderBy('code')->get(['code','name']);
        if($active->isNotEmpty()) return $active;
        $all=DB::table('sys_currencies')->orderBy('code')->get(['code','name']);
        if($all->isNotEmpty()) return $all;
        $tenant=$this->access->tenantId();
        return collect([DB::table('tenant_institutions')->where('id',$tenant)->value('currency_code')])
            ->merge(DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->whereNotNull('currency_code')->distinct()->pluck('currency_code'))
            ->filter()->map(fn($c)=>strtoupper((string)$c))->unique()->sort()->values()
            ->map(fn($c)=>(object)['code'=>$c,'name'=>$c]);
    }
    public static function normaliseNumber(string $number): string
    { return strtoupper(preg_replace('/[\s-]+/','',$number)); }
    /** Keyed hash: account numbers are short, so a plain digest could be reversed by enumeration. */
    public static function numberHash(string $number): string
    { return hash_hmac('sha256',self::normaliseNumber($number),(string)config('app.key')); }

    private function hasActivity(int $id): bool
    {
        $tenant=$this->access->tenantId();
        if(DB::table('acc_bank_reconciliations')->where('tenant_id',$tenant)->where('bank_account_id',$id)->exists()) return true;
        return Schema::hasColumn('pay_transactions','bank_account_id')
            && DB::table('pay_transactions')->where('tenant_id',$tenant)->where('bank_account_id',$id)->exists();
    }

    private function validate(Request $request, ?AccBankAccount $existing=null): array
    {
        $tenant=$this->access->tenantId();
        $codes=$this->currencies()->pluck('code')->all();
        $data=$request->validate([
            'branch_id'=>['required','integer',Rule::exists('branch_offices','id')->where('tenant_id',$tenant)],
            'account_name'=>'required|string|max:255',
            'bank_name'=>'required|string|max:255',
            'account_number'=>[$existing ? 'nullable' : 'required','string','min:4','max:34','regex:/^[A-Za-z0-9][A-Za-z0-9 -]*$/'],
            'currency_code'=>['required','string','size:3',Rule::in($codes)],
            'gl_account_id'=>['required','integer'],
            'status'=>['required',Rule::in(array_keys(self::STATUSES))],
        ],[
            'account_number.regex'=>'Use letters, digits, spaces or hyphens only.',
            'currency_code.in'=>'Select a configured currency.',
        ]);
        $this->access->assertBranch((int)$data['branch_id']);
        $gl=$this->eligibleGl($tenant,$existing?->id)->where('gl.id',(int)$data['gl_account_id'])->first(['gl.id','gl.currency_code']);
        if(!$gl) throw ValidationException::withMessages(['gl_account_id'=>'Select an active, postable asset account that is not linked to another bank account or cashbox.']);
        if($gl->currency_code && strtoupper($gl->currency_code)!==strtoupper($data['currency_code']))
            throw ValidationException::withMessages(['gl_account_id'=>"The GL account is kept in {$gl->currency_code}; it must match the bank account currency."]);
        $data['currency_code']=strtoupper($data['currency_code']);
        $number=trim((string)($data['account_number'] ?? ''));
        unset($data['account_number']);
        if($number!==''){
            $hash=self::numberHash($number);
            $dupe=DB::table('acc_bank_accounts')->where('tenant_id',$tenant)->where('account_number_hash',$hash)
                ->whereRaw('LOWER(bank_name) = ?',[mb_strtolower(trim($data['bank_name']))])
                ->when($existing,fn($q)=>$q->where('id','!=',$existing->id))->exists();
            if($dupe) throw ValidationException::withMessages(['account_number'=>'This account number is already registered for this bank.']);
            $data['account_number_encrypted']=Crypt::encryptString(self::normaliseNumber($number));
            $data['account_number_hash']=$hash;
        }
        return $data;
    }
    private function requireInnoDB(): void
    {
        if(!\App\Support\Database\MySqlFamily::is()) return;
        $engine=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['acc_bank_accounts']);
        abort_unless($engine && strtoupper($engine->engine)==='INNODB',503,'Convert acc_bank_accounts to InnoDB before financial master-data writes.');
    }
    /** Audit values never carry the account number, encrypted or hashed. */
    private static function auditable(array $attributes): array
    { return array_diff_key($attributes,array_flip(['account_number_encrypted','account_number_hash'])); }

    public function create(Request $request): AccBankAccount
    {
        $this->access->update('accounting.bank_accounts.create');$this->requireInnoDB();
        return DB::transaction(function() use($request){
            $data=$this->validate($request);
            $account=AccBankAccount::query()->create(array_merge($data,['tenant_id'=>$this->access->tenantId()]));
            $this->access->audit('accounting.bank_account.created','acc_bank_accounts',$account->id,[],self::auditable($account->getAttributes()));
            return $account;
        });
    }
    public function update(Request $request,int $id): AccBankAccount
    {
        $this->access->update('accounting.bank_accounts.update');$this->requireInnoDB();
        return DB::transaction(function() use($request,$id){
            $account=$this->access->scope(AccBankAccount::query())->lockForUpdate()->findOrFail($id);
            $data=$this->validate($request,$account);
            if($this->hasActivity($id)){
                foreach(self::LOCKED_AFTER_ACTIVITY as $field=>$label){
                    if((string)$account->{$field}!==(string)$data[$field])
                        throw ValidationException::withMessages([$field=>"Cannot change the {$label} after reconciliations or settlements reference this account."]);
                }
                if(isset($data['account_number_hash']) && $data['account_number_hash']!==$account->account_number_hash)
                    throw ValidationException::withMessages(['account_number'=>'Cannot change the account number after reconciliations or settlements reference this account.']);
            }
            $before=self::auditable($account->getAttributes());$account->fill($data)->save();
            $this->access->audit('accounting.bank_account.updated','acc_bank_accounts',$account->id,$before,self::auditable($account->getAttributes()));
            return $account->refresh();
        });
    }
}
