<?php

namespace App\Http\Requests\Review;

use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'score' => ['required', 'integer', 'min:0', 'max:10'],
            'ease_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'system_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'features_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'score.required' => 'Escolha uma nota de 0 a 10.',
            'score.min' => 'A nota vai de 0 a 10.',
            'score.max' => 'A nota vai de 0 a 10.',
            'comment.max' => 'O comentário deve ter no máximo 1000 caracteres.',
        ];
    }
}
