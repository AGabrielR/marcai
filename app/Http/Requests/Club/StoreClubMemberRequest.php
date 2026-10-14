<?php

namespace App\Http\Requests\Club;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClubMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->currentOrFail()->id;

        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'club_plan_id' => ['required', 'integer', Rule::exists('club_plans', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'started_on' => ['nullable', 'date_format:Y-m-d'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'Escolha o cliente.',
            'customer_id.exists' => 'Cliente inválido.',
            'club_plan_id.required' => 'Escolha o plano.',
            'club_plan_id.exists' => 'Plano inválido.',
        ];
    }
}
