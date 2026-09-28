<?php

namespace App\Http\Requests\Order;

use App\Support\TenantContext;

class StorePanelOrderRequest extends StoreOrderRequest
{
    public function authorize(): bool
    {
        abort_unless(app(TenantContext::class)->currentOrFail()->sellsProducts(), 404);

        return true;
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'scheduled_date.after_or_equal' => 'Não é possível lançar pedido para uma data que já passou.',
            'customer_name.required' => 'Informe o nome do cliente.',
            'customer_phone.required' => 'Informe o telefone do cliente.',
        ]);
    }
}
