<?php

namespace App\Http\Requests\Location;

use App\Services\PlanLimitService;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:255'],
            'active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da unidade.',
            'address.max' => 'O endereço deve ter no máximo 255 caracteres.',
            'reference.max' => 'O ponto de referência deve ter no máximo 255 caracteres.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tenant = app(TenantContext::class)->current();

            if (! $tenant) {
                return;
            }

            $limits = app(PlanLimitService::class);

            if (! $limits->canAddLocation($tenant)) {
                $validator->errors()->add('name', $limits->locationMessage($tenant));
            }
        });
    }
}
