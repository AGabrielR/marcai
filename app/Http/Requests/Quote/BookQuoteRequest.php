<?php

namespace App\Http\Requests\Quote;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

class BookQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $today = now(app(TenantContext::class)->currentOrFail()->timezone)->toDateString();

        return [
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'start_time' => ['required', 'date_format:H:i'],
            'fulfillment' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Enums\FulfillmentType::values())],
            'delivery_address' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'scheduled_date.required' => 'Escolha o dia.',
            'scheduled_date.after_or_equal' => 'Escolha um dia a partir de hoje.',
            'start_time.required' => 'Escolha o horário.',
            'delivery_address.max' => 'O endereço deve ter no máximo 255 caracteres.',
        ];
    }
}
