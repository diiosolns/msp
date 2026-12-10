<?php
namespace App\Http\Requests\Payments;
use App\Http\Requests\BaseFormRequest;
class ReconcilePaymentsRequest extends BaseFormRequest {
    public function rules(): array { return ['transaction_ids'=>['required','array','min:1'],'transaction_ids.*'=>['integer','distinct'],'date'=>['nullable','date']]; }
}
