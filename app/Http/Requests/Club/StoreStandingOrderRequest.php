<?php

namespace App\Http\Requests\Club;

use App\Enums\FulfillmentType;
use App\Models\ClubMembership;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStandingOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->currentOrFail();
        $tenantId = $tenant->id;

        if (! $tenant->sellsProducts()) {
            return [
                'weekday' => ['required', 'integer', 'between:0,6'],
                'start_time' => ['required', 'date_format:H:i'],
                'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('tenant_id', $tenantId)->where('active', true)->whereNull('deleted_at')],
                'professional_id' => ['nullable', 'integer', Rule::exists('professionals', 'id')->where('tenant_id', $tenantId)->where('active', true)->whereNull('deleted_at')],
                'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
                'active' => ['boolean'],
            ];
        }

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
            'start_time.required' => app(TenantContext::class)->currentOrFail()->sellsProducts() ? 'Escolha a janela.' : 'Escolha o horário.',
            'service_id.required' => 'Escolha o serviço.',
            'service_id.exists' => 'Serviço inválido ou inativo.',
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

            if (! $tenant->sellsProducts()) {
                $this->validateService($validator);

                return;
            }

            if ((int) $this->input('fulfillment') === FulfillmentType::Entrega->value && ! $tenant->usesDelivery()) {
                $validator->errors()->add('fulfillment', 'Este negócio não faz entrega no momento.');
            }
        });
    }

    protected function validateService(Validator $validator): void
    {
        if ($validator->errors()->has('service_id')) {
            return;
        }

        $membership = $this->membership();

        if ($membership && ! $membership->plan?->services()->withoutGlobalScope('tenant')->where('services.id', (int) $this->input('service_id'))->exists()) {
            $validator->errors()->add('service_id', 'Este serviço não está no clube da assinante. Escolha um serviço que o clube cobre.');
        }
    }

    protected function membership(): ?ClubMembership
    {
        $membership = $this->route('membership');

        return $membership instanceof ClubMembership ? $membership : null;
    }
}
