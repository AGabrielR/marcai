<?php

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementAudience;
use App\Enums\UserRole;
use App\Services\AnnouncementService;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class StoreTeamAnnouncementRequest extends StoreAnnouncementRequest
{
    public function rules(): array
    {
        $tenant = app(TenantContext::class)->currentOrFail();

        return parent::rules() + [
            'audience' => ['required', 'integer', Rule::in(AnnouncementAudience::teamValues())],
            'user_ids' => ['nullable', 'array', 'required_if:audience,'.AnnouncementAudience::Escolhidos->value],
            'user_ids.*' => [
                'integer',
                Rule::exists('users', 'id')
                    ->where('tenant_id', $tenant->id)
                    ->where('role', UserRole::Funcionario->value)
                    ->where('active', true)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'user_ids.required_if' => 'Escolha ao menos uma pessoa da equipe.',
            'user_ids.*.exists' => 'Escolha só pessoas da sua equipe com acesso ativo.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $recipients = app(AnnouncementService::class)->recipientsFor(
                app(TenantContext::class)->currentOrFail(),
                AnnouncementAudience::from((int) $this->input('audience')),
                ['user_ids' => $this->input('user_ids', [])]
            );

            if ($recipients->isEmpty()) {
                $validator->errors()->add('audience', 'Ninguém da sua equipe tem acesso ativo ao painel. Crie os acessos em Equipe.');
            }
        });
    }
}
