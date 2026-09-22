<?php

namespace App\Http\Requests\Appearance;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAppearanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'primary_color' => ['required', 'string', 'max:9'],
            'secondary_color' => ['required', 'string', 'max:9'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'remove_logo' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'primary_color.required' => 'Escolha a cor principal.',
            'secondary_color.required' => 'Escolha a cor secundária.',
            'logo.image' => 'O arquivo enviado deve ser uma imagem.',
            'logo.mimes' => 'Formatos aceitos: JPG, PNG, WEBP ou SVG.',
            'logo.max' => 'A imagem deve ter no máximo 2 MB.',
        ];
    }
}
