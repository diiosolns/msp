<?php

namespace App\Http\Requests\Loans;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApproveLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check(); // Tenant, permission and branch checks occur in controller/service.
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approved', 'rejected', 'returned'])],
            'approved_amount' => ['required_if:decision,approved', 'nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'notes' => ['required_if:decision,rejected,returned', 'nullable', 'string', 'max:2000'],
        ];
    }
}
