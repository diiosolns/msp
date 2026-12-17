<?php
namespace App\Services\Accounting;

use Illuminate\Support\Arr;

/** Column-level registry. Never exposes encrypted banking details or untrusted JSON. */
final class AccountingModuleSchema
{
    public static function all(): array
    {
        return [
            'chart-of-accounts'=>[
                'table'=>'acc_chart_of_accounts','title'=>'Chart of Accounts','route'=>'accounting.chart-of-accounts','date'=>'created_at',
                'search'=>['account_code','account_name'], 'columns'=>['account_code'=>'Code','account_name'=>'Account','account_type'=>'Type','normal_balance'=>'Normal balance','currency_code'=>'Currency','status'=>'Status'],
                'fields'=>[
                    'account_code'=>['Code','text','required|string|max:100','e.g. 1100-001','Unique account code within the institution.'],
                    'account_name'=>['Account name','text','required|string|max:255','e.g. Cash on Hand','Descriptive general-ledger account name.'],
                    'account_type'=>['Account type','select','required|in:asset,liability,equity,income,expense','','Choose the accounting classification.','type'],
                    'normal_balance'=>['Normal balance','select','required|in:debit,credit','','Typical balance side for this account.','normal'],
                    'parent_account_id'=>['Parent account','select','nullable|integer','','Optional parent for hierarchical chart of accounts.','gl'],
                    'currency_code'=>['Currency','select','nullable|string|size:3','Multi-currency (no fixed currency)','Leave blank for a multi-currency account.','currencies'],
                    'is_control_account'=>['Control account','checkbox','boolean','','Control accounts summarize subsidiary ledgers.'],
                    'allow_manual_posting'=>['Allow manual posting','checkbox','boolean','','Restrict direct journal entry when disabled.'],
                    'status'=>['Status','select','required|in:active,inactive','','Account availability.','status'],
                ],'unique'=>'account_code','write'=>true],
            'journals'=>[
                'table'=>'acc_journal_entries','title'=>'Journal Entries','route'=>'accounting.journals','date'=>'posting_date','branch'=>true,
                'search'=>['journal_number','description','source_module'], 'columns'=>['journal_number'=>'Journal no.','posting_date'=>'Posting date','description'=>'Description','currency_code'=>'Currency','total_debit'=>'Debits','total_credit'=>'Credits','status'=>'Status'],
                'write'=>true,'fields'=>[]],
            'balances'=>[
                'table'=>'acc_account_balances','title'=>'Account Balances','route'=>'accounting.balances','date'=>null,'branch_nullable'=>true,
                'search'=>[], 'columns'=>['account_id'=>'GL account','fiscal_period_id'=>'Fiscal period','opening_debit'=>'Opening debit','opening_credit'=>'Opening credit','period_debit'=>'Period debit','period_credit'=>'Period credit','closing_debit'=>'Closing debit','closing_credit'=>'Closing credit'], 'write'=>false],
            'mappings'=>[
                'table'=>'acc_gl_mappings','title'=>'GL Mappings','route'=>'accounting.mappings','date'=>'created_at',
                'search'=>['source_event','product_type'], 'columns'=>['source_event'=>'Source event','product_type'=>'Product','debit_account_id'=>'Debit account','credit_account_id'=>'Credit account','active'=>'Active'],
                'fields'=>[
                    'source_event'=>['Source event','select','required|string|max:255','Select the system event…','System event that triggers the accounting rule.','events'],
                    'product_type'=>['Product type','select','nullable|string|max:255','All products (general rule)','Leave as all products for a general rule; a product-specific rule wins over it.','product_types'],
                    'product_id'=>['Specific product','select','nullable|integer|min:1','Every product of this type','Optional: limit the rule to one product of the chosen type.','products'],
                    'debit_account_id'=>['Debit account','select','required|integer','','Debit GL account for this event.','gl'],
                    'credit_account_id'=>['Credit account','select','required|integer|different:debit_account_id','','Credit GL account (must differ).','gl'],
                    'debit_source'=>['Debit account comes from','select','required|string','','Use the payment channel when the money moves through a cashbox, bank or provider.','debit_sources'],
                    'credit_source'=>['Credit account comes from','select','required|string','','Use the payment channel when the money moves through a cashbox, bank or provider.','credit_sources'],
                    'active'=>['Active','checkbox','boolean','','Enable this mapping for integration.'],
                ],'write'=>true],
            'periods'=>[
                'table'=>'acc_fiscal_periods','title'=>'Fiscal Periods','route'=>'accounting.periods','date'=>'start_date','date_end'=>'end_date',
                'search'=>[], 'columns'=>['fiscal_year_id'=>'Fiscal year','period_number'=>'Period','start_date'=>'Start','end_date'=>'End','status'=>'Status','closed_at'=>'Closed at'], 'write'=>false],
            'expenses'=>[
                'table'=>'acc_expenses','title'=>'Expenses','route'=>'accounting.expenses','date'=>'expense_date','branch'=>true,
                'search'=>['expense_number','description'], 'columns'=>['expense_number'=>'Expense no.','expense_date'=>'Expense date','description'=>'Description','amount'=>'Amount','currency_code'=>'Currency','status'=>'Status'],
                'fields'=>[
                    'branch_id'=>['Branch','select','required|integer','','Branch incurring the expense.','branches'],
                    'expense_number'=>['Expense number','text','nullable|string|max:100','','Unique reference for this expense.'],
                    'category_id'=>['Expense category','select','required|integer','','Select an active category.','categories'],
                    'vendor_id'=>['Vendor','select','nullable|integer','','Optional supplier or payee.','vendors'],
                    'description'=>['Description','textarea','required|string|max:5000','e.g. Office internet subscription for October 2026','Explain what the expense relates to.'],
                    'expense_date'=>['Expense date','date','required|date_format:Y-m-d','','Date the expense was incurred.'],
                    'amount'=>['Amount','number','required|numeric|gt:0|decimal:0,4','e.g. 125000.0000','Expense amount, excluding tax where applicable.'],
                    'currency_code'=>['Currency','select','required|string|size:3','','Currency of the expense.','currencies'],
                    'tax_amount'=>['Tax amount','number','required|numeric|min:0|decimal:0,4','e.g. 22500.0000','Tax amount included separately.'],
                    'payment_account_id'=>['Payment GL account','select','nullable|integer','','Optional payment account; no payment is made by saving.','gl'],
                ],'write'=>true,'unique'=>'expense_number','sequence'=>['expense_number'=>'expense']],
            'expense-categories'=>[
                'table'=>'acc_expense_categories','title'=>'Expense Categories','route'=>'accounting.expense-categories','date'=>'created_at',
                'search'=>['code','name'], 'columns'=>['code'=>'Code','name'=>'Category','gl_account_id'=>'GL account','status'=>'Status'],
                'fields'=>[
                    'code'=>['Code','text','nullable|string|max:100','','Unique expense category code.'],
                    'name'=>['Name','text','required|string|max:255','e.g. Utilities','Name shown in expense forms.'],
                    'gl_account_id'=>['GL expense account','select','required|integer','','Account to classify the expense.','gl'],
                    'status'=>['Status','select','required|in:active,inactive','','Only active categories can be selected.','status'],
                ],'write'=>true,'unique'=>'code','sequence'=>['code'=>'expense_category']],
            'vendors'=>[
                'table'=>'acc_vendors','title'=>'Vendors','route'=>'accounting.vendors','date'=>'created_at',
                'search'=>['vendor_code','name','phone','email'], 'columns'=>['vendor_code'=>'Code','name'=>'Vendor','phone'=>'Phone','email'=>'Email','status'=>'Status'],
                'fields'=>[
                    'vendor_code'=>['Vendor code','text','nullable|string|max:100','','Unique supplier reference.'],
                    'name'=>['Vendor name','text','required|string|max:255','e.g. ABC Office Supplies Ltd','Registered supplier or payee name.'],
                    'tax_number'=>['Tax identification number','text','nullable|string|max:255','e.g. TIN 123-456-789','Optional tax registration identifier.'],
                    'phone'=>['Phone number','text','nullable|string|max:255','e.g. +255 712 345 678','Include country code where applicable.'],
                    'email'=>['Email address','email','nullable|email|max:255','e.g. accounts@example.co.tz','Optional finance contact.'],
                    'address'=>['Address','textarea','nullable|string|max:5000','e.g. Nyerere Road, Dar es Salaam','Registered or correspondence address.'],
                    'status'=>['Status','select','required|in:active,inactive','','Vendor availability.','status'],
                ],'write'=>true,'unique'=>'vendor_code','sequence'=>['vendor_code'=>'vendor']],
        ];
    }
    public static function get(string $key): array
    {
        abort_unless(isset(self::all()[$key]),404);
        return self::all()[$key];
    }
}
