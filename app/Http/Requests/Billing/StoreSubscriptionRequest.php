<?php

namespace App\Http\Requests\Billing;

use App\Enums\SubscriptionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'commission' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'status' => ['required', 'integer', Rule::in(SubscriptionStatus::values())],
            'cycle' => ['nullable', 'integer', Rule::in(\App\Enums\BillingCycle::values())],
            'started_on' => ['required', 'date_format:Y-m-d'],
            'trial_ends_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'tenant_id.required' => 'Escolha o cliente.',
            'price.required' => 'Informe o valor cobrado.',
            'commission.required' => 'Informe a comissão.',
            'status.required' => 'Informe a situação da assinatura.',
            'started_on.required' => 'Informe a data de início.',
        ];
    }
}
