<?php

namespace App\Http\Requests\PublicSite;

use App\Rules\BrazilianPhone;
use App\Support\DemoTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFreePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'niche' => ['required', 'string', Rule::in(DemoTemplates::keys())],
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'phone' => ['required', 'string', new BrazilianPhone],
            'contact_name' => ['nullable', 'string', 'max:60'],
            'city' => ['nullable', 'string', 'max:60'],
            'instagram' => ['nullable', 'string', 'max:60'],
            'origin' => ['nullable', 'string', 'max:60'],
            'seller' => ['nullable', 'integer'],
            'website' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'niche.required' => 'Escolha o tipo do seu negócio.',
            'name.required' => 'Informe o nome do seu negócio.',
            'name.min' => 'Informe o nome do seu negócio.',
            'phone.required' => 'Informe o seu WhatsApp.',
        ];
    }
}
