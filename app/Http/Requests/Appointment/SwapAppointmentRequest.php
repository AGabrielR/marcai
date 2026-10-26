<?php

namespace App\Http\Requests\Appointment;

use Illuminate\Foundation\Http\FormRequest;

class SwapAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'with' => ['required', 'integer'],
            'keep_status' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'with.required' => 'Escolha com quem trocar.',
        ];
    }
}
