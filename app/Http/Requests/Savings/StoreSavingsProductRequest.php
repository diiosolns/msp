<?php
namespace App\Http\Requests\Savings;
use App\Http\Requests\BaseFormRequest;
class StoreSavingsProductRequest extends BaseFormRequest {
    public function rules(): array { return ['code'=>['required','string','max:30'],'name'=>['required','string','max:150'],'interest_rate'=>['nullable','numeric','min:0','max:100'],'minimum_balance'=>['nullable','numeric','min:0']]; }
}
