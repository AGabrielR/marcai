<?php

namespace App\Http\Requests\OnlinePayment;

use App\Services\OnlinePaymentService;
use Illuminate\Foundation\Http\FormRequest;

class ConnectGatewayRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(OnlinePaymentService::class)->availableFor(app(\App\Support\TenantContext::class)->current()), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'access_token' => ['required', 'string', 'min:20', 'max:300', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'webhook_secret' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'access_token.required' => 'Cole o Access Token de produção do Mercado Pago.',
            'access_token.min' => 'Esse Access Token parece incompleto.',
            'access_token.regex' => 'O Access Token tem só letras, números e traços. Confira se não colou espaço ou outro texto junto.',
        ];
    }
}
