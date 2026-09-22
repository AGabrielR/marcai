<?php

namespace App\Http\Requests\Billing;

use App\Enums\CostRecurrence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'recurrence' => ['required', 'integer', Rule::in(CostRecurrence::values())],
            'active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do custo.',
            'amount.required' => 'Informe o valor.',
            'recurrence.required' => 'Informe a recorrência.',
        ];
    }
}
