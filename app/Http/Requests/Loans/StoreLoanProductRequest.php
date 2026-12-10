<?php
namespace App\Http\Requests\Loans;
use App\Http\Requests\BaseFormRequest;
class StoreLoanProductRequest extends BaseFormRequest {
    public function rules(): array { return ['code'=>['required','string','max:30'],'name'=>['required','string','max:150'],'interest_rate'=>['required','numeric','min:0','max:100'],'minimum_amount'=>['required','numeric','min:0'],'maximum_amount'=>['required','numeric','gte:minimum_amount'],'description'=>['nullable','string']]; }
}
