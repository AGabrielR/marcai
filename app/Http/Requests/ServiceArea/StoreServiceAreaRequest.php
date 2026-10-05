<?php

namespace App\Http\Requests\ServiceArea;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceAreaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->currentOrFail();

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('service_areas', 'name')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->ignore($this->ignoredId())],
            'travel_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da região.',
            'name.unique' => 'Já existe uma região com esse nome.',
            'name.max' => 'O nome pode ter até 80 caracteres.',
            'travel_minutes.required' => 'Informe quanto tempo leva para chegar.',
            'travel_minutes.max' => 'O tempo para chegar pode ser de até 240 minutos.',
            'fee.numeric' => 'Informe a taxa em reais.',
            'fee.max' => 'A taxa pode ser de até R$ 9.999.',
        ];
    }

    protected function ignoredId(): ?int
    {
        return null;
    }
}
