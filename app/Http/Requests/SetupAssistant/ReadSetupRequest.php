<?php

namespace App\Http\Requests\SetupAssistant;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ReadSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'text' => ['nullable', 'string', 'max:4000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ];
    }

    public function messages(): array
    {
        return [
            'text.max' => 'Escreva no máximo 4.000 caracteres.',
            'image.image' => 'Envie uma foto.',
            'image.mimes' => 'A foto precisa ser JPG, PNG ou WEBP.',
            'image.max' => 'A foto precisa ter no máximo 8 MB.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (blank($this->input('text')) && ! $this->hasFile('image')) {
                $validator->errors()->add('text', 'Escreva seus serviços e horários ou mande uma foto da tabela.');
            }
        });
    }
}
