<?php

namespace App\Http\Requests\Professional;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class UpdateProfessionalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'role' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'location_ids' => ['nullable', 'array'],
            'location_ids.*' => ['integer', $this->locationRule()],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', $this->serviceRule()],
            'color' => ['required', 'string', 'max:9'],
            'active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do profissional.',
            'email.email' => 'Informe um e-mail válido.',
            'color.required' => 'Escolha uma cor para o profissional.',
            'location_ids.*.exists' => 'Selecione uma unidade válida.',
            'service_ids.*.exists' => 'Selecione um serviço válido.',
        ];
    }

    protected function locationRule(): Exists
    {
        $tenant = app(TenantContext::class)->current();

        return Rule::exists('locations', 'id')->where('tenant_id', $tenant?->id);
    }

    protected function serviceRule(): Exists
    {
        $tenant = app(TenantContext::class)->current();

        return Rule::exists('services', 'id')->where('tenant_id', $tenant?->id);
    }
}
