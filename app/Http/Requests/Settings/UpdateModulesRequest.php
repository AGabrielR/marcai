<?php

namespace App\Http\Requests\Settings;

use App\Models\ClubMembership;
use App\Support\TenantModules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateModulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return collect(TenantModules::keys())
            ->mapWithKeys(fn (string $key) => ["modules.{$key}" => ['required', 'boolean']])
            ->prepend(['required', 'array'], 'modules')
            ->all();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->boolean('modules.club')) {
                return;
            }

            $members = ClubMembership::query()->covering()->count();

            if ($members > 0) {
                $validator->errors()->add(
                    'modules.club',
                    $members === 1
                        ? 'Há 1 assinatura ativa no clube. Cancele ou pause antes de desligar.'
                        : "Há {$members} assinaturas ativas no clube. Cancele ou pause antes de desligar."
                );
            }
        });
    }
}
