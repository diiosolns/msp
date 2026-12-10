<?php
namespace App\Http\Requests\Accounting;
use App\Http\Requests\BaseFormRequest;
class PostJournalRequest extends BaseFormRequest {
    public function rules(): array { return ['branch_id'=>['nullable','integer'],'posting_date'=>['required','date'],'document_date'=>['nullable','date'],'description'=>['required','string','max:1000'],'lines'=>['required','array','min:2'],'lines.*.account_id'=>['required','integer'],'lines.*.debit'=>['required','numeric','min:0'],'lines.*.credit'=>['required','numeric','min:0'],'lines.*.description'=>['nullable','string','max:500']]; }
}
