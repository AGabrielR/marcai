<?php

namespace App\Http\Requests\Professional;

use App\Services\PlanLimitService;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class StoreProfessionalRequest extends FormRequest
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
            'deposit_to_self' => ['boolean'],
            'pix_key' => ['nullable', 'string', 'max:140', 'required_if_accepted:deposit_to_self'],
            'pix_name' => ['nullable', 'string', 'max:120'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.\App\Services\ProfilePhotoService::MAX_KB],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do profissional.',
            'email.email' => 'Informe um e-mail válido.',
            'color.required' => 'Escolha uma cor para o profissional.',
            'pix_key.required_if_accepted' => 'Informe a chave Pix para receber o sinal na conta do profissional.',
            'location_ids.*.exists' => 'Selecione uma unidade válida.',
            'service_ids.*.exists' => 'Selecione um serviço válido.',
            'photo.mimes' => 'A foto precisa ser JPG, PNG ou WEBP.',
            'photo.max' => 'A foto pode ter até 8 MB.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            \App\Http\Requests\Account\UpdateProfilePhotoRequest::checkPixels($validator, $this->file('photo'), 'photo');

            $tenant = app(TenantContext::class)->current();

            if (! $tenant) {
                return;
            }

            $limits = app(PlanLimitService::class);

            if (! $limits->canAddProfessional($tenant)) {
                $validator->errors()->add('name', $limits->professionalMessage($tenant));
            }
        });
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
