<?php
namespace App\Http\Requests\Savings;
use App\Http\Requests\BaseFormRequest;
class PostSavingsTransactionRequest extends BaseFormRequest {
    public function rules(): array { return ['savings_account_id'=>['required','integer'],'transaction_type'=>['required','in:deposit,withdrawal'],'amount'=>['required','numeric','gt:0'],'value_date'=>['required','date'],'reference'=>['nullable','string','max:100']]; }
}
