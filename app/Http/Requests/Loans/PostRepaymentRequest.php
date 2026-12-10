<?php
namespace App\Http\Requests\Loans;
use App\Http\Requests\BaseFormRequest;
class PostRepaymentRequest extends BaseFormRequest {
    public function rules(): array { return ['loan_account_id'=>['required','integer'],'amount'=>['required','numeric','gt:0'],'value_date'=>['required','date'],'payment_method'=>['required','string','max:50'],'reference'=>['nullable','string','max:100']]; }
}
