<?php

namespace App\Http\Requests\Club;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreClubPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->currentOrFail()->id;

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'limited' => ['required', 'boolean'],
            'uses_per_cycle' => ['nullable', 'required_if_accepted:limited', 'integer', 'min:1', 'max:999'],
            'per_week' => ['boolean'],
            'per_package' => ['boolean'],
            'includes_delivery' => ['boolean'],
            'restricted' => ['boolean'],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i'],
            'active' => ['boolean'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        $products = (bool) app(TenantContext::class)->current()?->sellsProducts();
        $noun = $products ? 'produto' : 'serviço';

        return [
            'name.required' => 'Dê um nome ao plano.',
            'price.required' => 'Informe a mensalidade.',
            'uses_per_cycle.required_if_accepted' => $products ? 'Informe quantos itens por mês, ou marque "À vontade".' : 'Informe quantas vezes por mês, ou marque "À vontade".',
            'uses_per_cycle.min' => $products ? 'O mínimo é 1 item por mês. Para ilimitado, marque "À vontade".' : 'O mínimo é 1 uso por mês. Para ilimitado, marque "À vontade".',
            'service_ids.required' => "Escolha ao menos um {$noun} que o plano cobre.",
            'service_ids.min' => "Escolha ao menos um {$noun} que o plano cobre.",
            'service_ids.*.exists' => ucfirst($noun).' inválido.',
            'weekdays.*.between' => 'Dia da semana inválido.',
            'starts_at.date_format' => 'Informe um horário válido.',
            'ends_at.date_format' => 'Informe um horário válido.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->boolean('restricted') || $validator->errors()->isNotEmpty()) {
                return;
            }

            $days = array_unique(array_map('intval', (array) $this->input('weekdays', [])));
            $from = (string) $this->input('starts_at');
            $to = (string) $this->input('ends_at');

            if (! $days) {
                $validator->errors()->add('weekdays', 'Escolha ao menos um dia em que o plano vale.');

                return;
            }

            if (($from === '') !== ($to === '')) {
                $validator->errors()->add('starts_at', 'Informe o horário de início e de fim, ou deixe os dois em branco para valer o dia todo.');

                return;
            }

            if ($from !== '' && $to <= $from) {
                $validator->errors()->add('ends_at', 'O fim precisa ser depois do início.');

                return;
            }

            if (count($days) === 7 && $from === '') {
                $validator->errors()->add('weekdays', 'Desmarque algum dia ou informe o horário. Para valer sempre, escolha "Qualquer dia e horário".');
            }
        });
    }
}
