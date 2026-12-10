<?php
namespace App\Http\Requests\Loans;
use App\Http\Requests\BaseFormRequest;
class StoreLoanApplicationRequest extends BaseFormRequest {
    public function rules(): array { return ['branch_id'=>['required','integer'],'client_id'=>['required','integer'],'loan_product_id'=>['required','integer'],'requested_amount'=>['required','numeric','gt:0'],'term'=>['required','integer','min:1','max:600'],'purpose'=>['nullable','string','max:2000']]; }
}
