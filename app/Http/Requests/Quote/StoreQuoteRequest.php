<?php

namespace App\Http\Requests\Quote;

use App\Rules\BrazilianPhone;
use App\Services\QuoteService;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->currentOrFail();

        return [
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('tenant_id', $tenant->id)->where('active', true)->whereNotNull('quote_form')->whereNull('deleted_at')],
            'professional_id' => ['nullable', 'integer'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'details' => ['nullable', 'array'],
            'details.*' => ['nullable', 'string', 'max:60'],
            'preferred_days' => ['nullable', 'array', 'max:7'],
            'preferred_days.*' => ['integer', 'between:0,6'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', new BrazilianPhone],
            'images' => ['nullable', 'array', 'max:'.QuoteService::MAX_IMAGES],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.QuoteService::MAX_IMAGE_KB],
            'website' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_id.required' => 'Escolha o que você quer orçar.',
            'service_id.exists' => 'Este serviço não aceita pedido de orçamento.',
            'description.required' => 'Conte a sua ideia.',
            'description.min' => 'Conte um pouco mais sobre a sua ideia.',
            'description.max' => 'A ideia pode ter até 2000 caracteres.',
            'customer_name.required' => 'Informe o seu nome.',
            'customer_phone.required' => 'Informe o seu WhatsApp.',
            'images.max' => 'Envie no máximo '.QuoteService::MAX_IMAGES.' fotos.',
            'images.*.mimes' => 'As fotos precisam ser JPG, PNG ou WEBP.',
            'images.*.max' => 'Cada foto pode ter até 6 MB.',
        ];
    }
}
