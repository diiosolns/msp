<?php
namespace App\Http\Requests\Accounting;
use App\Http\Requests\BaseFormRequest;
class ReverseJournalRequest extends BaseFormRequest {
    public function rules(): array { return ['reason'=>['required','string','min:5','max:1000']]; }
}
