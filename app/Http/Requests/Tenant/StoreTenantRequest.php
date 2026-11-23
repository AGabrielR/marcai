<?php

namespace App\Http\Requests\Tenant;

use App\Rules\BrazilianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('tenants', 'slug')],
            'segment' => ['nullable', 'string', 'max:100'],
            'mode' => ['required', 'integer', Rule::in(\App\Enums\TenantMode::values())],
            'delivery_enabled' => ['boolean'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', new BrazilianPhone],
            'address' => ['nullable', 'string', 'max:255'],
            'active' => ['boolean'],
            'is_demo' => ['boolean'],
            'referred_by_id' => ['nullable', 'integer', Rule::exists('tenants', 'id')->withoutTrashed()],
            'primary_color' => ['required', 'string', 'max:9'],
            'secondary_color' => ['required', 'string', 'max:9'],
            'timezone' => ['required', 'string', 'max:64'],
            'slot_interval_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'min_notice_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'reminder_minutes_before' => ['nullable', 'integer', 'min:1', 'max:240'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'subscription_status' => ['nullable', 'integer', Rule::in(\App\Enums\SubscriptionStatus::values())],
            'subscription_price' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'subscription_cycle' => ['nullable', 'integer', Rule::in(\App\Enums\BillingCycle::values())],
            'subscription_commission' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'started_on' => ['nullable', 'date_format:Y-m-d'],
            'subscription_trial_ends_on' => ['nullable', 'date_format:Y-m-d'],
            'subscription_founder' => ['nullable', 'boolean'],

            'owner_name' => ['required', 'string', 'max:255'],
            'owner_phone' => [
                'nullable',
                'string',
                new BrazilianPhone,
                Rule::unique('users', 'phone'),
            ],
            'owner_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'owner_password' => ['required', 'string', 'min:8'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do cliente.',
            'slug.required' => 'Informe o subdomínio.',
            'slug.regex' => 'O subdomínio deve conter apenas letras minúsculas, números e hífens.',
            'slug.unique' => 'Este subdomínio já está em uso ou pertence a um cliente removido há menos de 90 dias.',
            'email.email' => 'Informe um e-mail válido.',
            'mode.required' => 'Escolha o que este cliente vende.',
            'plan_id.exists' => 'Plano inválido.',
            'partner_id.exists' => 'Parceiro inválido.',
            'subscription_price.numeric' => 'Informe um valor válido para a mensalidade.',
            'subscription_commission.numeric' => 'Informe um valor válido para a comissão.',
            'mode.in' => 'Modo inválido.',
            'delivery_fee.numeric' => 'Informe uma taxa de entrega válida.',
            'primary_color.required' => 'Escolha a cor principal.',
            'secondary_color.required' => 'Escolha a cor secundária.',
            'timezone.required' => 'Informe o fuso horário.',
            'slot_interval_minutes.required' => 'Informe o intervalo entre agendamentos.',
            'slot_interval_minutes.min' => 'O intervalo mínimo é de 5 minutos.',
            'slot_interval_minutes.max' => 'O intervalo máximo é de 240 minutos.',
            'min_notice_minutes.required' => 'Informe a antecedência mínima.',
            'max_advance_days.required' => 'Informe com quantos dias de antecedência é possível agendar.',
            'owner_name.required' => 'Informe o nome do responsável.',
            'owner_email.unique' => 'Este e-mail já está em uso.',
            'owner_phone.unique' => 'Este telefone já está em uso por outro acesso.',
            'owner_password.required' => 'Informe a senha de acesso.',
            'owner_password.min' => 'A senha deve ter no mínimo 8 caracteres.',
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            if (blank($this->input('owner_email')) && blank($this->input('owner_phone'))) {
                $validator->errors()->add(
                    'owner_email',
                    'Informe o e-mail ou o telefone de acesso do responsável.'
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('owner_phone')) {
            $this->merge([
                'owner_phone' => \App\Support\Phone::normalize($this->input('owner_phone')),
            ]);
        }
    }
}
