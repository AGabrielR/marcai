<?php

namespace App\Http\Requests\Quote;

use App\Services\QuoteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateQuoteSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pix_key' => ['nullable', 'string', 'max:140'],
            'pix_name' => ['nullable', 'string', 'max:120'],
            'quote_deposit_hours' => ['required', 'integer', Rule::in(QuoteService::DEPOSIT_HOURS)],
        ];
    }

    public function messages(): array
    {
        return [
            'pix_key.max' => 'A chave Pix pode ter até 140 caracteres.',
            'pix_name.max' => 'O nome pode ter até 120 caracteres.',
            'quote_deposit_hours.required' => 'Escolha o prazo do sinal.',
            'quote_deposit_hours.in' => 'Escolha um prazo da lista.',
        ];
    }
}
