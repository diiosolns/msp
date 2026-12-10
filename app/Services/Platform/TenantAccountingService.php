<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantAccountingService
{
    public function template(): array
    {
        $rows = [
            ['1000','Assets','asset',null,'core'],['1100','Cash and Cash Equivalents','asset','1000','core'],
            ['1110','Cash on Hand','asset','1100','core'],['1120','Main Operating Bank','asset','1100','core'],
            ['1200','Loan Portfolio','asset','1000','lending'],['1210','Loans Receivable','asset','1200','lending'],
            ['1220','Interest Receivable','asset','1200','lending'],['1230','Allowance for Expected Credit Losses','asset','1200','lending','credit'],
            ['1300','Other Assets','asset','1000','core'],['1310','Office Equipment','asset','1300','core'],
            ['2000','Liabilities','liability',null,'core'],['2100','Borrowings','liability','2000','core'],
            ['2110','Bank Loans Payable','liability','2100','core'],['2200','Other Liabilities','liability','2000','core'],
            ['2210','Accrued Expenses','liability','2200','core'],['2220','Taxes Payable','liability','2200','core'],
            ['2300','Customer Savings and Deposits','liability','2000','savings'],
            ['2310','Customer Savings Payable','liability','2300','savings'],
            ['2320','Interest Payable on Savings','liability','2300','savings'],
            ['3000','Equity','equity',null,'core'],['3100','Capital','equity','3000','core'],
            ['3110','Owner Capital','equity','3100','core'],['3200','Retained Earnings','equity','3000','core'],
            ['3300','Current Year Earnings','equity','3000','core'],
            ['4000','Income','income',null,'core'],['4100','Interest Income','income','4000','lending'],
            ['4110','Loan Interest Income','income','4100','lending'],['4200','Fee Income','income','4000','lending'],
            ['4210','Loan Processing Fees','income','4200','lending'],['4220','Penalty Income','income','4200','lending'],
            ['5000','Expenses','expense',null,'core'],['5100','Administrative Expenses','expense','5000','core'],
            ['5110','Staff Salaries','expense','5100','core'],['5120','Office Rent','expense','5100','core'],
            ['5130','Internet and Utilities','expense','5100','core'],
            ['5200','Loan Impairment Expenses','expense','5000','lending'],
            ['5210','Expected Credit Loss Expense','expense','5200','lending'],
            ['5300','Bank Charges','expense','5000','core'],
            ['5400','Savings Interest Expense','expense','5000','savings'],
        ];
        return array_map(fn($r) => [
            'account_code'=>$r[0], 'account_name'=>$r[1], 'account_type'=>$r[2],
            'parent_code'=>$r[3], 'group'=>$r[4],
            'normal_balance'=>$r[5] ?? (in_array($r[2],['asset','expense']) ? 'debit':'credit'),
            'is_control_account'=>in_array($r[0],['1210','1220','2310']),
            'allow_manual_posting'=>in_array($r[0],['1120','3110','5110','5120','5130','5300']),
            'status'=>'active',
        ], $rows);
    }

    public function accounts(int $tenantId)
    {
        return DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->orderBy('account_code')->get();
    }

    public function initialize(int $tenantId, array $rows, string $currency): int
    {
        return DB::transaction(function () use ($tenantId,$rows,$currency) {
            // Serialize concurrent setup requests against the institution record.
            DB::table('tenant_institutions')->where('id',$tenantId)->lockForUpdate()->first() ?: abort(404);
            $existing = DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->pluck('id','account_code')->all();
            $selected = collect($rows)->keyBy('account_code');
            foreach ($selected as $row) {
                if (!empty($row['parent_code']) && !$selected->has($row['parent_code']) && !isset($existing[$row['parent_code']])) {
                    throw ValidationException::withMessages(['accounts'=>'Parent account '.$row['parent_code'].' is missing for '.$row['account_code'].'.']);
                }
            }
            $pending = $selected->all(); $created = 0;
            while ($pending) {
                $progress = false;
                foreach ($pending as $code=>$row) {
                    $parent = $row['parent_code'] ?? null;
                    if ($parent && !isset($existing[$parent])) continue;
                    if ($parent && isset($existing[$parent])) {
                        $parentType = isset($selected[$parent]) ? $selected[$parent]['account_type'] : DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->where('id',$existing[$parent])->value('account_type');
                        if ($parentType !== $row['account_type']) throw ValidationException::withMessages(['accounts'=>'Parent and child types differ for '.$code]);
                    }
                    if (!isset($existing[$code])) {
                        $id = DB::table('acc_chart_of_accounts')->insertGetId([
                            'tenant_id'=>$tenantId,'account_code'=>$code,'account_name'=>$row['account_name'],
                            'account_type'=>$row['account_type'],'normal_balance'=>$row['normal_balance'],
                            'parent_account_id'=>$parent ? $existing[$parent] : null,
                            'currency_code'=>$currency,'is_control_account'=>!empty($row['is_control_account']),
                            'allow_manual_posting'=>!empty($row['allow_manual_posting']),
                            'status'=>$row['status'] ?? 'active','created_at'=>now(),'updated_at'=>now(),
                        ]);
                        $existing[$code]=$id; $created++;
                    }
                    unset($pending[$code]); $progress=true;
                }
                if (!$progress) throw ValidationException::withMessages(['accounts'=>'Account hierarchy contains a cycle or missing parent.']);
            }
            return $created;
        });
    }

    public function update(int $tenantId, int $id, array $data): void
    {
        DB::transaction(function () use ($tenantId,$id,$data) {
            $account=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->where('id',$id)->lockForUpdate()->first();
            abort_unless($account,404);
            if ($data['account_code'] !== $account->account_code && $this->referenced($tenantId,$id)) {
                throw ValidationException::withMessages(['account_code'=>'Cannot change the code of a referenced account.']);
            }
            $parentId = null;
            if (!empty($data['parent_code'])) {
                $parent=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->where('account_code',$data['parent_code'])->first();
                if (!$parent || $parent->id === $id) throw ValidationException::withMessages(['parent_code'=>'Invalid parent account.']);
                $ancestor=$parent;
                while ($ancestor) {
                    if ($ancestor->id === $id) throw ValidationException::withMessages(['parent_code'=>'Circular account hierarchy.']);
                    $ancestor=$ancestor->parent_account_id ? DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->where('id',$ancestor->parent_account_id)->first() : null;
                }
                if ($parent->account_type !== $data['account_type']) throw ValidationException::withMessages(['parent_code'=>'Parent and child must have the same account type.']);
                $parentId=$parent->id;
            }
            if ($this->referenced($tenantId,$id) && ($account->account_type !== $data['account_type'] || $account->normal_balance !== $data['normal_balance'])) {
                throw ValidationException::withMessages(['account_type'=>'Cannot change the classification of a referenced account.']);
            }
            DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->where('id',$id)->update([
                'account_code'=>$data['account_code'],'account_name'=>$data['account_name'],
                'account_type'=>$data['account_type'],'normal_balance'=>$data['normal_balance'],
                'parent_account_id'=>$parentId,'currency_code'=>$data['currency_code'] ?: null,
                'is_control_account'=>!empty($data['is_control_account']),
                'allow_manual_posting'=>!empty($data['allow_manual_posting']),
                'status'=>$data['status'],'updated_at'=>now(),
            ]);
        });
    }

    public function delete(int $tenantId, int $id): void
    {
        DB::transaction(function () use ($tenantId,$id) {
            $account=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->where('id',$id)->lockForUpdate()->first();
            abort_unless($account,404);
            if ($this->referenced($tenantId,$id)) throw ValidationException::withMessages(['account'=>'This account is in use. Deactivate it instead of deleting it.']);
            DB::table('acc_chart_of_accounts')->where('tenant_id',$tenantId)->where('id',$id)->delete();
        });
    }

    public function referenced(int $tenantId, int $id): bool
    {
        $refs = [
            ['acc_chart_of_accounts','parent_account_id'],['acc_journal_lines','account_id'],
            ['acc_account_balances','account_id'],['acc_gl_mappings','debit_account_id'],
            ['acc_gl_mappings','credit_account_id'],['acc_bank_accounts','gl_account_id'],
            ['acc_cashboxes','gl_account_id'],['acc_expense_categories','gl_account_id'],
            ['acc_expenses','payment_account_id'],
        ];
        foreach ($refs as [$table,$column]) {
            if (DB::table($table)->where('tenant_id',$tenantId)->where($column,$id)->exists()) return true;
        }
        return false;
    }
}
