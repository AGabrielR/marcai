<?php

namespace App\Http\Requests\Prospect;

use App\Enums\ProspectStatus;
use App\Rules\BrazilianPhone;
use App\Support\DemoTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProspectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', new BrazilianPhone],
            'instagram' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'niche' => ['sometimes', 'required', 'string', Rule::in(DemoTemplates::keys())],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'uses_other_system' => ['sometimes', 'boolean'],
            'whatsapp_invalid' => ['sometimes', 'boolean'],
            'current_system' => ['sometimes', 'nullable', 'string', 'max:80'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'required', 'integer', Rule::in(ProspectStatus::values())],
            'next_follow_up_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->has('phone') || ! $this->has('instagram')) {
                return;
            }

            if (blank($this->input('phone')) && blank($this->input('instagram'))) {
                $validator->errors()->add('phone', 'Informe o WhatsApp ou o Instagram.');
            }
        });
    }
}
