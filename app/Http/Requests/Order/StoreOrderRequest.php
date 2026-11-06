<?php

namespace App\Http\Requests\Order;

use App\Enums\FulfillmentType;
use App\Rules\BrazilianPhone;
use App\Support\BookingRelease;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'fulfillment' => ['required', 'integer', Rule::in(FulfillmentType::values())],
            'delivery_address' => ['nullable', 'string', 'max:255'],
            'location_id' => ['nullable', 'integer'],
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(app(TenantContext::class)->currentOrFail()->timezone)->toDateString()],
            'start_time' => ['required', 'date_format:H:i'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:20', new BrazilianPhone],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'website' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Escolha ao menos um produto.',
            'items.min' => 'Escolha ao menos um produto.',
            'items.*.quantity.min' => 'A quantidade mínima é 1.',
            'items.*.quantity.max' => 'A quantidade máxima é 999.',
            'fulfillment.required' => 'Escolha entre retirada e entrega.',
            'delivery_address.max' => 'O endereço deve ter no máximo 255 caracteres.',
            'scheduled_date.required' => 'Escolha uma data.',
            'scheduled_date.after_or_equal' => 'Não é possível pedir para datas passadas.',
            'start_time.required' => 'Escolha uma janela de entrega.',
            'customer_name.required' => 'Informe seu nome.',
            'customer_phone.required' => 'Informe seu telefone.',
            'customer_email.email' => 'Informe um e-mail válido.',
            'notes.max' => 'A observação deve ter no máximo 500 caracteres.',
            'website.prohibited' => 'Não foi possível concluir. Recarregue a página e tente de novo.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tenant = app(TenantContext::class)->current();

            if (! $tenant || ! is_string($this->input('scheduled_date'))) {
                return;
            }

            $release = BookingRelease::for($tenant);

            if (! $release->allows($this->input('scheduled_date'))) {
                $validator->errors()->add('scheduled_date', $release->notice ?? 'Essa data ainda não está aberta para pedidos.');
            }
        });
    }
}
