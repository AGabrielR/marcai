<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slot_interval_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'min_notice_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'booking_window' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Enums\BookingWindow::values())],
            'release_day' => ['nullable', 'required_if:booking_window,'.\App\Enums\BookingWindow::Mensal->value, 'integer', 'min:1', 'max:28'],
            'release_time' => ['nullable', 'required_if:booking_window,'.\App\Enums\BookingWindow::Mensal->value, 'date_format:H:i'],
            'release_confirmation' => ['boolean'],
            'reminder_minutes_before' => ['required', 'integer', 'min:1', 'max:240'],
            'locations_enabled' => ['boolean'],
            'professionals_enabled' => ['boolean'],
            'any_professional_enabled' => ['boolean'],
            'any_professional_rule' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Enums\AnyProfessionalRule::values())],
            'payment_alerts_enabled' => ['boolean'],
            'payment_alert_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'orders_per_window' => ['nullable', 'integer', 'min:0', 'max:999'],
            'delivery_enabled' => ['boolean'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'whatsapp_template' => ['required', 'string', 'max:800'],
            'whatsapp_templates' => ['nullable', 'array'],
            'whatsapp_templates.*' => ['nullable', 'string', 'max:800'],
            'timezone' => ['required', 'string', 'max:64'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'slot_interval_minutes.required' => 'Informe o intervalo entre agendamentos.',
            'slot_interval_minutes.min' => 'O intervalo mínimo é de 5 minutos.',
            'slot_interval_minutes.max' => 'O intervalo máximo é de 240 minutos.',
            'min_notice_minutes.required' => 'Informe a antecedência mínima.',
            'release_day.max' => 'Escolha um dia entre 1 e 28, para valer em todos os meses.',
            'release_day.min' => 'Escolha um dia entre 1 e 28, para valer em todos os meses.',
            'release_day.required_if' => 'Informe o dia do mês em que a agenda abre.',
            'release_time.required_if' => 'Informe a hora em que a agenda abre.',
            'release_time.date_format' => 'Informe a hora no formato 09:00.',
            'max_advance_days.required' => 'Informe com quantos dias de antecedência é possível agendar.',
            'reminder_minutes_before.required' => 'Informe com quantos minutos de antecedência avisar.',
            'payment_alert_hours.min' => 'O aviso de cobrança não pode ser antes de 1 hora.',
            'payment_alert_hours.max' => 'O aviso de cobrança não pode passar de 30 dias.',
            'reminder_minutes_before.min' => 'A antecedência do aviso deve ser de ao menos 1 minuto.',
            'reminder_minutes_before.max' => 'A antecedência do aviso deve ser de no máximo 240 minutos.',
            'orders_per_window.min' => 'Use 0 para janela sem limite.',
            'delivery_fee.numeric' => 'Informe uma taxa de entrega válida.',
            'delivery_fee.max' => 'A taxa de entrega parece alta demais.',
            'whatsapp_template.required' => 'Escreva a mensagem do WhatsApp.',
            'whatsapp_template.max' => 'A mensagem deve ter no máximo 800 caracteres.',
            'whatsapp_templates.*.max' => 'Cada mensagem deve ter no máximo 800 caracteres.',
            'timezone.required' => 'Informe o fuso horário.',
        ];
    }
}
