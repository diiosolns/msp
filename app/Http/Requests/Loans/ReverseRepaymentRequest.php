<?php
namespace App\Http\Requests\Loans;
use App\Http\Requests\BaseFormRequest;
class ReverseRepaymentRequest extends BaseFormRequest {
    public function rules(): array { return ['reason'=>['required','string','min:5','max:1000']]; }
}
