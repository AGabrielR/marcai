<?php

namespace App\Http\Requests\Prospect;

use App\Support\DemoTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportProspectsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'list' => ['required', 'string', 'max:30000'],
            'niche' => ['required', 'string', Rule::in(DemoTemplates::keys())],
            'city' => ['nullable', 'string', 'max:80'],
            'create_demo' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'list.required' => 'Cole a lista, um contato por linha.',
        ];
    }
}
