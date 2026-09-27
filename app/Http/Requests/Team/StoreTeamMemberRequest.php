<?php

namespace App\Http\Requests\Team;

use App\Models\User;
use App\Rules\BrazilianPhone;
use App\Services\PlanLimitService;
use App\Services\TeamService;
use App\Support\Phone;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->memberId())],
            'phone' => ['nullable', 'string', new BrazilianPhone, Rule::unique('users', 'phone')->ignore($this->memberId())],
            'password' => $this->passwordRules(),
            'professional_id' => [
                'nullable',
                'integer',
                Rule::exists('professionals', 'id')
                    ->where('tenant_id', app(TenantContext::class)->currentOrFail()->id)
                    ->whereNull('deleted_at'),
                Rule::unique('users', 'professional_id')->ignore($this->memberId()),
            ],
            'active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome de quem vai usar este acesso.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já é usado por outro acesso do Marcaí. Use outro e-mail ou entre só pelo telefone.',
            'phone.unique' => 'Este telefone já é usado por outro acesso do Marcaí. Use outro telefone ou entre só pelo e-mail.',
            'password.required' => 'Defina a senha de acesso.',
            'password.min' => 'A senha precisa ter ao menos 8 caracteres.',
            'professional_id.exists' => 'Selecione um profissional válido.',
            'professional_id.unique' => 'Este profissional já tem um acesso. Edite o acesso dele em vez de criar outro.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (blank($this->input('email')) && blank($this->input('phone'))) {
                $validator->errors()->add('email', 'Informe o e-mail ou o telefone de acesso.');
            }

            $tenant = app(TenantContext::class)->currentOrFail();
            $limits = app(PlanLimitService::class);
            $professionalId = filled($this->input('professional_id')) ? (int) $this->input('professional_id') : null;

            if (! $limits->canSaveStaff($tenant, $professionalId, $this->member())) {
                $validator->errors()->add('name', $limits->staffMessage($tenant));
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => filled($this->input('email')) ? trim((string) $this->input('email')) : null,
            'phone' => Phone::normalize($this->input('phone')),
            'professional_id' => filled($this->input('professional_id')) ? $this->input('professional_id') : null,
        ]);
    }

    protected function memberId(): ?int
    {
        return null;
    }

    protected function member(): ?User
    {
        return $this->memberId() ? app(TeamService::class)->findOrFail($this->memberId()) : null;
    }

    protected function passwordRules(): array
    {
        return ['required', 'string', Password::min(8)];
    }
}
