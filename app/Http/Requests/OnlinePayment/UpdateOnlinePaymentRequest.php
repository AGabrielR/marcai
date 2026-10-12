<?php

namespace App\Http\Requests\OnlinePayment;

use App\Enums\OnlinePaymentMode;
use App\Services\OnlinePaymentService;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOnlinePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(OnlinePaymentService::class)->availableFor(app(\App\Support\TenantContext::class)->current()), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'integer', Rule::in(OnlinePaymentMode::values())],
            'deposit_percent' => ['nullable', 'integer', 'min:10', 'max:100'],
            'hold_minutes' => ['required', 'integer', Rule::in(OnlinePaymentService::HOLD_MINUTES)],
        ];
    }

    public function messages(): array
    {
        return [
            'deposit_percent.min' => 'O sinal precisa ser de pelo menos 10%.',
            'deposit_percent.max' => 'O sinal vai até 100% (o valor inteiro).',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tenant = app(TenantContext::class)->current();

            if ((int) $this->input('mode') !== OnlinePaymentMode::Desligado->value && $tenant && ! app(OnlinePaymentService::class)->connected($tenant)) {
                $validator->errors()->add('mode', 'Conecte a conta do Mercado Pago antes de pedir Pix no site.');
            }
        });
    }
}
