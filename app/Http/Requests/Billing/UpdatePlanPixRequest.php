<?php

namespace App\Http\Requests\Billing;

use App\Support\PixCode;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanPixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pix_monthly_code' => ['nullable', 'string', 'max:512'],
            'pix_annual_code' => ['nullable', 'string', 'max:512'],
            'monthly_qr' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'annual_qr' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_monthly_qr' => ['boolean'],
            'remove_annual_qr' => ['boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $plan = $this->route('plan');

            foreach (['pix_monthly_code' => \App\Enums\BillingCycle::Mensal, 'pix_annual_code' => \App\Enums\BillingCycle::Anual] as $field => $cycle) {
                $code = trim((string) $this->input($field));

                if ($code === '' || $validator->errors()->has($field)) {
                    continue;
                }

                if (! PixCode::valid($code)) {
                    $validator->errors()->add($field, 'Este código Pix está incompleto ou foi copiado errado. Copie de novo o "Pix copia e cola" inteiro.');

                    continue;
                }

                $amount = PixCode::amount($code);
                $expected = $plan?->pixAmountFor($cycle);

                if ($amount !== null && $expected !== null && abs($amount - $expected) >= 0.01) {
                    $validator->errors()->add($field, sprintf(
                        'Este Pix cobra R$ %s, mas o plano %s custa R$ %s. Confira se não colou o código de outro plano.',
                        number_format($amount, 2, ',', '.'),
                        $cycle === \App\Enums\BillingCycle::Anual ? 'anual' : 'mensal',
                        number_format($expected, 2, ',', '.'),
                    ));
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'monthly_qr.mimes' => 'Envie o QR code como imagem JPG, PNG ou WEBP.',
            'annual_qr.mimes' => 'Envie o QR code como imagem JPG, PNG ou WEBP.',
        ];
    }
}
