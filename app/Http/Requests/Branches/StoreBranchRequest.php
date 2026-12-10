<?php
namespace App\Http\Requests\Branches;
use App\Http\Requests\BaseFormRequest;
class StoreBranchRequest extends BaseFormRequest {
    public function rules(): array { return ['code'=>['required','string','max:30'],'name'=>['required','string','max:150'],'phone'=>['nullable','string','max:30'],'email'=>['nullable','email'],'address'=>['nullable','string','max:1000'],'status'=>['nullable','in:active,inactive']]; }
}
