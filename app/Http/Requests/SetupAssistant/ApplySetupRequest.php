<?php

namespace App\Http\Requests\SetupAssistant;

use App\Enums\Weekday;
use App\Services\SetupAssistantService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplySetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'services' => ['present', 'array', 'max:'.SetupAssistantService::MAX_SERVICES],
            'services.*.name' => ['required', 'string', 'max:255'],
            'services.*.description' => ['nullable', 'string', 'max:1000'],
            'services.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'services.*.minutes' => ['nullable', 'integer', 'min:5', 'max:600'],
            'apply_hours' => ['boolean'],
            'days' => ['array'],
            'days.*.weekday' => ['required', 'integer', Rule::in(Weekday::values())],
            'days.*.active' => ['required', 'boolean'],
            'days.*.ranges' => ['array'],
            'days.*.ranges.*.opens_at' => ['required', 'date_format:H:i'],
            'days.*.ranges.*.closes_at' => ['required', 'date_format:H:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'services.*.name.required' => 'Informe o nome.',
            'services.*.price.numeric' => 'Informe um valor válido.',
            'services.*.minutes.min' => 'A duração precisa ter pelo menos 5 minutos.',
            'services.*.minutes.max' => 'A duração pode ter no máximo 600 minutos.',
            'days.*.ranges.*.opens_at.date_format' => 'Horário de abertura inválido.',
            'days.*.ranges.*.closes_at.date_format' => 'Horário de fechamento inválido.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $applyHours = $this->boolean('apply_hours') && $this->input('days', []) !== [];

            if ($this->input('services', []) === [] && ! $applyHours) {
                $validator->errors()->add('services', 'Não sobrou nada para cadastrar.');
            }

            foreach ($this->input('days', []) as $dayIndex => $day) {
                foreach ($day['ranges'] ?? [] as $rangeIndex => $range) {
                    if (($range['closes_at'] ?? '') <= ($range['opens_at'] ?? '')) {
                        $validator->errors()->add("days.{$dayIndex}.ranges.{$rangeIndex}.closes_at", 'O fechamento deve ser depois da abertura.');
                    }
                }
            }
        });
    }
}
