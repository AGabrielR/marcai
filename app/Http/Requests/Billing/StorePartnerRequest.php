<?php

namespace App\Http\Requests\Billing;

use App\Rules\BrazilianPhone;
use Illuminate\Foundation\Http\FormRequest;

class StorePartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', new BrazilianPhone],
            'document' => ['nullable', 'string', 'max:30'],
            'active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do parceiro.',
            'email.email' => 'Informe um e-mail válido.',
        ];
    }
}
