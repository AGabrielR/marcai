<?php

namespace App\Http\Requests\Assistant;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class SendAssistantMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'text' => ['nullable', 'string', 'max:4000'],
            'file' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'text.max' => 'Escreva no máximo 4.000 caracteres por mensagem.',
            'file.mimes' => 'Mande uma foto (JPG, PNG ou WEBP) ou um PDF.',
            'file.max' => 'O arquivo precisa ter no máximo 10 MB.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (blank($this->input('text')) && ! $this->hasFile('file')) {
                $validator->errors()->add('text', 'Escreva uma mensagem ou mande uma foto ou PDF.');
            }
        });
    }
}
