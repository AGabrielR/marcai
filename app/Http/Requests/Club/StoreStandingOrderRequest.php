<?php

namespace App\Http\Requests\Club;

use App\Enums\FulfillmentType;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStandingOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(TenantContext::class)->currentOrFail()->sellsProducts(), 404);

        return true;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->currentOrFail()->id;

        return [
            'weekday' => ['required', 'integer', 'between:0,6'],
            'start_time' => ['required', 'date_format:H:i'],
            'fulfillment' => ['required', 'integer', Rule::in(FulfillmentType::values())],
            'delivery_address' => ['nullable', 'required_if:fulfillment,'.FulfillmentType::Entrega->value, 'string', 'max:500'],
            'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'active' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('tenant_id', $tenantId)->where('active', true)->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ];
    }

    public function messages(): array
    {
        return [
            'weekday.required' => 'Escolha o dia da semana.',
            'start_time.required' => 'Escolha a janela.',
            'delivery_address.required_if' => 'Informe o endereço de entrega.',
            'items.required' => 'Escolha ao menos um produto.',
            'items.min' => 'Escolha ao menos um produto.',
            'items.*.service_id.exists' => 'Produto inválido ou inativo.',
            'items.*.quantity.min' => 'A quantidade mínima é 1.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tenant = app(TenantContext::class)->currentOrFail();

            if ((int) $this->input('fulfillment') === FulfillmentType::Entrega->value && ! $tenant->usesDelivery()) {
                $validator->errors()->add('fulfillment', 'Este negócio não faz entrega no momento.');
            }
        });
    }
}
