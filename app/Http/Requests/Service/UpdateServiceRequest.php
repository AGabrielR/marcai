<?php

namespace App\Http\Requests\Service;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'slots' => ['required', 'integer', 'min:1', 'max:20'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
            'quote_form' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Enums\QuoteForm::values())],
            'place' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Enums\ServicePlace::values())],
            'color' => ['required', 'string', 'max:9'],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
            'remove_image' => ['boolean'],
            'active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do serviço.',
            'price.numeric' => 'Informe um valor numérico válido.',
            'slots.required' => 'Informe quantos horários o serviço consome.',
            'slots.min' => 'O serviço deve consumir ao menos 1 horário.',
            'slots.max' => 'O serviço pode consumir no máximo 20 horários.',
            'capacity.max' => 'A turma pode ter no máximo 200 vagas.',
            'color.required' => 'Escolha uma cor para o serviço.',
            'image.image' => 'Envie um arquivo de imagem.',
            'image.mimes' => 'A foto precisa ser JPG, PNG ou WEBP.',
            'image.max' => 'A foto precisa ter no máximo 4 MB.',
        ];
    }
}
