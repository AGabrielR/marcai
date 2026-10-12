<?php

namespace App\Http\Requests\Account;

use App\Services\ProfessionalService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDepositPixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(ProfessionalService::class)->ownProfessional($this->user()) !== null;
    }

    public function rules(): array
    {
        return [
            'pix_key' => ['nullable', 'string', 'max:140'],
            'pix_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $professional = app(ProfessionalService::class)->ownProfessional($this->user());

            if ($professional?->deposit_to_self && blank($this->input('pix_key'))) {
                $validator->errors()->add('pix_key', 'O estúdio manda o sinal para a sua chave. Para tirar a chave, peça ao estúdio para desligar isso antes.');
            }
        });
    }
}
