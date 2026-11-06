<?php

namespace App\Http\Requests\Assistant;

use App\Enums\Weekday;
use App\Models\AssistantMessage;
use App\Rules\BrazilianPhone;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyAssistantActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function type(): ?string
    {
        $message = $this->route('message');

        return $message instanceof AssistantMessage ? ($message->actions[(int) $this->route('index')]['type'] ?? null) : null;
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->currentOrFail();
        $hex = 'regex:/^#[0-9A-Fa-f]{6}$/';

        return match ($this->type()) {
            'examples' => [
                'data.items' => ['required', 'array', 'min:1', 'max:60'],
                'data.items.*.id' => ['required', 'integer', Rule::exists('services', 'id')->where('tenant_id', $tenant->id)->whereNull('deleted_at')],
                'data.items.*.name' => ['nullable', 'string', 'max:255'],
            ],
            'services' => [
                'data.items' => ['required', 'array', 'min:1', 'max:40'],
                'data.items.*.name' => ['required', 'string', 'max:255'],
                'data.items.*.description' => ['nullable', 'string', 'max:1000'],
                'data.items.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
                'data.items.*.minutes' => ['nullable', 'integer', 'min:5', 'max:600'],
            ],
            'hours' => [
                'data.days' => ['required', 'array', 'min:1'],
                'data.days.*.weekday' => ['required', 'integer', Rule::in(Weekday::values())],
                'data.days.*.active' => ['required', 'boolean'],
                'data.days.*.ranges' => ['required', 'array', 'min:1'],
                'data.days.*.ranges.*.opens_at' => ['required', 'date_format:H:i'],
                'data.days.*.ranges.*.closes_at' => ['required', 'date_format:H:i'],
            ],
            'contact' => [
                'data.phone' => ['nullable', 'string', 'max:30'],
                'data.address' => ['nullable', 'string', 'max:255'],
            ],
            'rules' => [
                'data.slot_interval_minutes' => ['nullable', 'integer', 'min:5', 'max:240'],
                'data.min_notice_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
                'data.max_advance_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            ],
            'team' => [
                'data.people' => ['required', 'array', 'min:1', 'max:20'],
                'data.people.*.name' => ['required', 'string', 'max:255'],
                'data.people.*.role' => ['nullable', 'string', 'max:100'],
                'data.people.*.services' => ['array'],
                'data.people.*.services.*' => ['string', 'max:255'],
            ],
            'colors' => [
                'data.primary_color' => ['required', 'string', $hex],
                'data.secondary_color' => ['nullable', 'string', $hex],
            ],
            'appointments' => [
                'data.items' => ['required', 'array', 'min:1', 'max:60'],
                'data.items.*.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::now($tenant->timezone ?: config('app.timezone'))->toDateString()],
                'data.items.*.time' => ['required', 'date_format:H:i'],
                'data.items.*.service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('tenant_id', $tenant->id)->whereNull('deleted_at')],
                'data.items.*.customer_name' => ['required', 'string', 'max:255'],
                'data.items.*.customer_phone' => ['required', 'string', 'max:20', new BrazilianPhone],
                'data.items.*.notes' => ['nullable', 'string', 'max:500'],
            ],
            default => ['data' => ['prohibited']],
        };
    }

    public function messages(): array
    {
        return [
            'data.items.*.name.required' => 'Informe o nome.',
            'data.items.*.minutes.min' => 'A duração precisa ter pelo menos 5 minutos.',
            'data.items.*.service_id.required' => 'Escolha o serviço.',
            'data.items.*.customer_name.required' => 'Informe o nome do cliente.',
            'data.items.*.customer_phone.required' => 'Informe o telefone do cliente.',
            'data.items.*.date.after_or_equal' => 'Só dá para importar de hoje em diante.',
            'data.people.*.name.required' => 'Informe o nome.',
            'data.primary_color.regex' => 'Cor inválida.',
            'data.secondary_color.regex' => 'Cor inválida.',
            'data.prohibited' => 'Essa proposta não pode ser aplicada.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->type() === 'hours') {
                foreach ($this->input('data.days', []) as $dayIndex => $day) {
                    foreach ($day['ranges'] ?? [] as $rangeIndex => $range) {
                        if (($range['closes_at'] ?? '') <= ($range['opens_at'] ?? '')) {
                            $validator->errors()->add("data.days.{$dayIndex}.ranges.{$rangeIndex}.closes_at", 'O fechamento deve ser depois da abertura.');
                        }
                    }
                }
            }

            if ($this->type() === 'contact' && blank($this->input('data.phone')) && blank($this->input('data.address'))) {
                $validator->errors()->add('data.phone', 'Informe o telefone ou o endereço.');
            }

            if ($this->type() === 'rules' && collect($this->input('data', []))->filter(fn ($value) => $value !== null && $value !== '')->isEmpty()) {
                $validator->errors()->add('data.slot_interval_minutes', 'Nenhuma regra para salvar.');
            }
        });
    }
}
