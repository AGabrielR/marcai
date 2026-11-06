<?php

namespace App\Http\Requests\Deposit;

use App\Services\DepositService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepositSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'manual_deposit_enabled' => ['required', 'boolean'],
            'manual_deposit_type' => ['required', Rule::in(['percent', 'fixed'])],
            'manual_deposit_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'manual_deposit_fixed' => ['nullable', 'numeric', 'min:1', 'max:99999.99'],
            'manual_deposit_hours' => ['required', 'integer', Rule::in(DepositService::HOURS)],
            'pix_key' => ['nullable', 'string', 'max:140'],
            'pix_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'manual_deposit_percent.min' => 'O sinal precisa ser de pelo menos 1%.',
            'manual_deposit_percent.max' => 'O sinal pode ser no máximo o valor inteiro (100%).',
            'manual_deposit_fixed.min' => 'O sinal precisa ser de pelo menos R$ 1,00.',
            'pix_key.max' => 'A chave Pix pode ter até 140 caracteres.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->boolean('manual_deposit_enabled')) {
                return;
            }

            if (blank($this->input('pix_key')) && blank(app(\App\Support\TenantContext::class)->currentOrFail()->pix_key)) {
                $validator->errors()->add('pix_key', 'Informe a chave Pix que vai receber o sinal.');
            }

            if ($this->input('manual_deposit_type') === 'fixed' && blank($this->input('manual_deposit_fixed'))) {
                $validator->errors()->add('manual_deposit_fixed', 'Informe o valor do sinal.');
            }

            if ($this->input('manual_deposit_type') === 'percent' && blank($this->input('manual_deposit_percent'))) {
                $validator->errors()->add('manual_deposit_percent', 'Informe a porcentagem do sinal.');
            }
        });
    }
}
