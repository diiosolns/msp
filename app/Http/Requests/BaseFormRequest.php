<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
abstract class BaseFormRequest extends FormRequest {
    public function authorize(): bool { return $this->user() !== null; }
    protected function prepareForValidation(): void {
        foreach(['email','phone','code','reference'] as $key) if(is_string($this->input($key))) $this->merge([$key=>trim($this->input($key))]);
    }
}
