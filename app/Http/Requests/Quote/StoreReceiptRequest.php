<?php

namespace App\Http\Requests\Quote;

use App\Services\QuoteService;
use Illuminate\Foundation\Http\FormRequest;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.QuoteService::MAX_IMAGE_KB],
        ];
    }

    public function messages(): array
    {
        return [
            'receipt.required' => 'Escolha o print ou o PDF do comprovante.',
            'receipt.mimes' => 'O comprovante precisa ser uma imagem (JPG, PNG ou WEBP) ou um PDF.',
            'receipt.max' => 'O comprovante pode ter até 6 MB.',
        ];
    }
}
