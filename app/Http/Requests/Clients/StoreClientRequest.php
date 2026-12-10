<?php
namespace App\Http\Requests\Clients;
use App\Http\Requests\BaseFormRequest;
class StoreClientRequest extends BaseFormRequest {
    public function rules(): array { return ['branch_id'=>['required','integer'],'first_name'=>['required','string','max:100'],'last_name'=>['required','string','max:100'],'phone'=>['nullable','string','max:30'],'email'=>['nullable','email','max:255'],'date_of_birth'=>['nullable','date','before:today'],'gender'=>['nullable','in:male,female,other'],'address'=>['nullable','string','max:1000']]; }
}
