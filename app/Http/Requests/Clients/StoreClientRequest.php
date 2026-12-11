<?php
namespace App\Http\Requests\Clients;
use App\Http\Requests\BaseFormRequest;
class StoreClientRequest extends BaseFormRequest {
    /** Permission is decided before validation so refused users get 403, not validation feedback (Phase 3). */
    protected string $permission = 'clients.create';
    public function authorize(): bool
    {
        return parent::authorize() && app(\App\Support\TenantAccess::class)->canManage($this->permission);
    }

    public function rules(): array { return ['branch_id'=>['required','integer'],'first_name'=>['required','string','max:100'],'last_name'=>['required','string','max:100'],'phone'=>['nullable','string','max:30'],'email'=>['nullable','email','max:255'],'date_of_birth'=>['nullable','date','before:today'],'gender'=>['nullable','in:male,female,other'],'address'=>['nullable','string','max:1000']]; }
}
