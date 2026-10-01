<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->sellsForPartner() === true;
    }

    public function rules(): array
    {
        return [
            'pix_key' => ['required', 'string', 'max:140'],
            'pix_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'pix_key.required' => 'Informe a chave Pix.',
        ];
    }
}
