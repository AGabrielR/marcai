<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'referral_max_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'max_professionals' => ['nullable', 'integer', 'min:1', 'max:999'],
            'max_locations' => ['nullable', 'integer', 'min:1', 'max:999'],
            'active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do plano.',
            'price.required' => 'Informe o preço do plano.',
            'referral_max_percent.required' => 'Informe o desconto máximo por indicação.',
        ];
    }
}
