<?php

namespace App\Http\Requests\ScheduleBlock;

use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class UpdateScheduleBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'all_day' => ['boolean'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i'],
            'location_id' => ['nullable', 'integer', $this->scopedRule('locations')],
            'professional_id' => ['nullable', 'integer', $this->scopedRule('professionals')],
            'pauses_access' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'starts_on.required' => 'Informe o primeiro dia fechado.',
            'ends_on.required' => 'Informe o último dia fechado.',
            'ends_on.after_or_equal' => 'O último dia não pode ser antes do primeiro.',
            'starts_at.date_format' => 'Informe um horário válido.',
            'ends_at.date_format' => 'Informe um horário válido.',
            'location_id.integer' => 'Selecione uma unidade válida.',
            'professional_id.integer' => 'Selecione um profissional válido.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->boolean('pauses_access') && (! $this->integer('professional_id') || ! $this->boolean('all_day'))) {
                $validator->errors()->add('pauses_access', 'Para tirar o acesso, escolha o profissional e marque o dia inteiro.');
            }

            if ($this->boolean('all_day')) {
                return;
            }

            $from = $this->string('starts_at')->toString();
            $to = $this->string('ends_at')->toString();

            if ($from === '' || $to === '') {
                $validator->errors()->add('starts_at', 'Informe o horário de início e de fim, ou marque o dia inteiro.');

                return;
            }

            if ($to <= $from) {
                $validator->errors()->add('ends_at', 'O fim do bloqueio precisa ser depois do início.');
            }
        });
    }

    protected function scopedRule(string $table): Exists
    {
        $tenant = app(TenantContext::class)->current();

        return Rule::exists($table, 'id')->where('tenant_id', $tenant?->id);
    }
}
