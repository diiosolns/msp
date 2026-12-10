<?php
namespace App\Http\Requests\Loans;
use App\Http\Requests\BaseFormRequest;
class DisburseLoanRequest extends BaseFormRequest {
    public function rules(): array { return ['disbursed_at'=>['required','date'],'first_due_date'=>['required','date','after_or_equal:disbursed_at'],'payment_method'=>['nullable','string','max:50']]; }
}
