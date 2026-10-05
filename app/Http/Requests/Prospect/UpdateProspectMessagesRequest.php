<?php

namespace App\Http\Requests\Prospect;

use App\Support\DemoTemplates;
use App\Support\ProspectMessages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProspectMessagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'variants' => ['present', 'array', 'max:'.ProspectMessages::MAX_VARIANTS],
            'variants.*.kind' => ['required', Rule::in(ProspectMessages::KINDS)],
            'variants.*.channel' => ['required', Rule::in(ProspectMessages::CHANNELS)],
            'variants.*.niche' => ['nullable', Rule::in(DemoTemplates::keys())],
            'variants.*.text' => ['required', 'string', 'max:1500'],
        ];
    }

    public function messages(): array
    {
        return [
            'variants.max' => 'Use no máximo '.ProspectMessages::MAX_VARIANTS.' variações.',
            'variants.*.text.required' => 'Escreva a mensagem ou remova esta variação.',
            'variants.*.text.max' => 'A mensagem pode ter até 1500 caracteres.',
        ];
    }
}
