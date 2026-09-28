<?php

namespace App\Http\Requests\Club;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClubPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->currentOrFail()->id;

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'limited' => ['required', 'boolean'],
            'uses_per_cycle' => ['nullable', 'required_if_accepted:limited', 'integer', 'min:1', 'max:999'],
            'active' => ['boolean'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Dê um nome ao clube.',
            'price.required' => 'Informe a mensalidade.',
            'uses_per_cycle.required_if_accepted' => 'Informe quantas vezes por mês, ou marque "À vontade".',
            'uses_per_cycle.min' => 'O mínimo é 1 uso por mês. Para ilimitado, marque "À vontade".',
            'service_ids.required' => 'Escolha ao menos um serviço que o clube cobre.',
            'service_ids.min' => 'Escolha ao menos um serviço que o clube cobre.',
            'service_ids.*.exists' => 'Serviço inválido.',
        ];
    }
}
