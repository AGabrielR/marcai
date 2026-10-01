<?php

namespace App\Http\Requests\Prospect;

use App\Enums\SubscriptionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertProspectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('active', true)->withoutTrashed()],
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'subscription_status' => ['required', 'integer', Rule::in(SubscriptionStatus::values())],
            'subscription_cycle' => ['nullable', 'integer', Rule::in(\App\Enums\BillingCycle::values())],
        ];
    }

    public function messages(): array
    {
        return [
            'plan_id.required' => 'Escolha o plano.',
        ];
    }
}
