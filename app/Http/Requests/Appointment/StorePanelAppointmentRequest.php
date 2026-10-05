<?php

namespace App\Http\Requests\Appointment;

use App\Enums\RecurrenceFrequency;
use App\Rules\BrazilianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePanelAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:20', new BrazilianPhone],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'frequency' => ['required', 'integer', Rule::in(RecurrenceFrequency::values())],
            'occurrences' => ['required', 'integer', 'min:1', 'max:52'],
            'at_home' => ['nullable', 'boolean'],
            'service_area_id' => ['nullable', 'integer'],
            'address' => ['nullable', 'string', 'max:160'],
            'address_reference' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_id.required' => 'Escolha um serviço.',
            'scheduled_date.required' => 'Escolha a data do primeiro atendimento.',
            'scheduled_date.date_format' => 'Data inválida.',
            'start_time.required' => 'Escolha um horário.',
            'start_time.date_format' => 'Horário inválido.',
            'customer_name.required' => 'Informe o nome do cliente.',
            'customer_phone.required' => 'Informe o telefone do cliente.',
            'customer_email.email' => 'Informe um e-mail válido.',
            'frequency.required' => 'Escolha a recorrência.',
            'occurrences.required' => 'Informe quantas vezes o atendimento se repete.',
            'occurrences.min' => 'O atendimento deve acontecer ao menos uma vez.',
            'occurrences.max' => 'A recorrência pode ter no máximo 52 repetições.',
            'notes.max' => 'A observação deve ter no máximo 500 caracteres.',
        ];
    }
}
