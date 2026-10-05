<?php

namespace App\Http\Requests\Quote;

use App\Services\QuoteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'duration_minutes' => ['required', 'integer', Rule::in(QuoteService::DURATIONS)],
            'sessions' => ['required', 'integer', 'min:1', 'max:10'],
            'professional_id' => ['nullable', 'integer'],
            'reply' => ['nullable', 'string', 'max:1000'],
            'needs_draft' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'price.required' => 'Informe o valor.',
            'deposit.numeric' => 'Informe o sinal em reais.',
            'duration_minutes.required' => 'Escolha quanto tempo leva cada sessão.',
            'duration_minutes.in' => 'Escolha uma duração da lista.',
            'sessions.required' => 'Informe quantas sessões.',
            'sessions.max' => 'Até 10 sessões por orçamento.',
        ];
    }
}
