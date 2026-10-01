<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanPixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pix_monthly_code' => ['nullable', 'string', 'max:512'],
            'pix_annual_code' => ['nullable', 'string', 'max:512'],
            'monthly_qr' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'annual_qr' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_monthly_qr' => ['boolean'],
            'remove_annual_qr' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'monthly_qr.mimes' => 'Envie o QR code como imagem JPG, PNG ou WEBP.',
            'annual_qr.mimes' => 'Envie o QR code como imagem JPG, PNG ou WEBP.',
        ];
    }
}
