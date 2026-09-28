<?php

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementAudience;
use App\Enums\TenantMode;
use App\Services\AnnouncementService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class StorePlatformAnnouncementRequest extends StoreAnnouncementRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'audience' => ['required', 'integer', Rule::in(AnnouncementAudience::platformValues())],
            'mode' => ['nullable', 'integer', Rule::in(TenantMode::values())],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $recipients = app(AnnouncementService::class)->recipientsFor(
                null,
                AnnouncementAudience::from((int) $this->input('audience')),
                ['mode' => $this->input('mode')]
            );

            if ($recipients->isEmpty()) {
                $validator->errors()->add('audience', 'Nenhum usuário ativo se encaixa nesse público.');
            }
        });
    }
}
