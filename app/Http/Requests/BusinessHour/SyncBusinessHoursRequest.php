<?php

namespace App\Http\Requests\BusinessHour;

use App\Enums\Weekday;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncBusinessHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'min:1'],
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
            'days.required' => 'Configure ao menos um dia da semana.',
            'days.*.ranges.*.opens_at.required' => 'Informe o horário de abertura.',
            'days.*.ranges.*.opens_at.date_format' => 'Horário de abertura inválido.',
            'days.*.ranges.*.closes_at.required' => 'Informe o horário de fechamento.',
            'days.*.ranges.*.closes_at.date_format' => 'Horário de fechamento inválido.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ($this->input('days', []) as $dayIndex => $day) {
                if (empty($day['active'])) {
                    continue;
                }

                $ranges = $day['ranges'] ?? [];

                if ($ranges === []) {
                    $validator->errors()->add(
                        "days.{$dayIndex}.ranges",
                        'Adicione ao menos um período para este dia ou marque-o como fechado.'
                    );

                    continue;
                }

                foreach ($ranges as $rangeIndex => $range) {
                    if (empty($range['opens_at']) || empty($range['closes_at'])) {
                        continue;
                    }

                    if ($range['closes_at'] <= $range['opens_at']) {
                        $validator->errors()->add(
                            "days.{$dayIndex}.ranges.{$rangeIndex}.closes_at",
                            'O fechamento deve ser depois da abertura.'
                        );
                    }
                }
            }
        });
    }
}
