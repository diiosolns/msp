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

    /** Nationality, region and next-of-kin relationship are selects with "Other": use the typed text when chosen. */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        \App\Support\FormOptions::resolveOther($this, 'nationality', 'region');
        \App\Support\FormOptions::resolveOtherRows($this, 'next_of_kin', 'relationship');
    }

    /**
     * Individual and organisational ("business") clients. Fields the registration form sends are validated here;
     * before Phase 4 only eight fields were kept and everything else (type, business name, income, ...) was dropped.
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer'],
            'client_type' => ['nullable', 'in:individual,business'],
            'first_name' => ['required_unless:client_type,business', 'nullable', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required_unless:client_type,business', 'nullable', 'string', 'max:100'],
            'business_name' => ['required_if:client_type,business', 'nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'alternate_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:male,female,other'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'employer' => ['nullable', 'string', 'max:255'],
            'monthly_income' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,4'],
            'address' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
