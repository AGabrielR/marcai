<?php

namespace App\Http\Requests\Deposit;

use Illuminate\Foundation\Http\FormRequest;

class SendDepositReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'receipt' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:6144'],
        ];
    }

    public function messages(): array
    {
        return [
            'receipt.required' => 'Escolha a foto ou o PDF do comprovante.',
            'receipt.mimes' => 'Envie uma foto (JPG, PNG ou WEBP) ou um PDF.',
            'receipt.max' => 'O comprovante precisa ter no máximo 6 MB.',
        ];
    }
}
