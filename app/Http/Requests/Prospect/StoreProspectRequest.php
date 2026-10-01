<?php

namespace App\Http\Requests\Prospect;

use App\Rules\BrazilianPhone;
use App\Support\DemoTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProspectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'required_without:instagram', 'string', new BrazilianPhone],
            'instagram' => ['nullable', 'required_without:phone', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:80'],
            'niche' => ['required', 'string', Rule::in(DemoTemplates::keys())],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'uses_other_system' => ['boolean'],
            'current_system' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'create_demo' => ['boolean'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required_without' => 'Informe o WhatsApp ou o Instagram.',
            'instagram.required_without' => 'Informe o WhatsApp ou o Instagram.',
        ];
    }
}
