<?php
namespace App\Http\Requests\Tenancy;
use App\Http\Requests\BaseFormRequest;
class ProvisionTenantRequest extends BaseFormRequest {
    public function rules(): array { return ['tenant.name'=>['required','string','max:200'],'tenant.code'=>['required','string','max:30'],'tenant.email'=>['nullable','email'],'tenant.phone'=>['nullable','string','max:30'],'tenant.status'=>['nullable','in:active,inactive,suspended'],'plan_id'=>['nullable','integer']]; }
}
