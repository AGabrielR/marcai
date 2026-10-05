<?php

namespace App\Http\Requests\Quote;

use Illuminate\Foundation\Http\FormRequest;

class DraftFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'feedback' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'feedback.required' => 'Conte o que você quer ajustar.',
            'feedback.min' => 'Conte um pouco mais sobre o ajuste.',
            'feedback.max' => 'O pedido de ajuste pode ter até 1000 caracteres.',
        ];
    }
}
