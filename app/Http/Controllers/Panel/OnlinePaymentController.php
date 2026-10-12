<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\OnlinePayment\ConnectGatewayRequest;
use App\Http\Requests\OnlinePayment\UpdateOnlinePaymentRequest;
use App\Services\OnlinePaymentService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;

class OnlinePaymentController extends Controller
{
    public function __construct(
        protected OnlinePaymentService $payments,
        protected TenantContext $context,
    ) {}

    public function connect(ConnectGatewayRequest $request): RedirectResponse
    {
        $tenant = $this->payments->connect(
            $this->context->currentOrFail(),
            $request->validated('access_token'),
            $request->validated('webhook_secret'),
        );

        return back()->with('success', "Conta do Mercado Pago conectada: {$tenant->payment_account_label}.");
    }

    public function test(): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        abort_unless($this->payments->availableFor($tenant), 404);

        return back()->with('success', $this->payments->testConnection($tenant));
    }

    public function disconnect(): RedirectResponse
    {
        abort_unless($this->payments->availableFor($this->context->current()), 404);

        $this->payments->disconnect($this->context->currentOrFail());

        return back()->with('success', 'Conta desconectada. O site deixou de pedir Pix.');
    }

    public function update(UpdateOnlinePaymentRequest $request): RedirectResponse
    {
        $this->payments->updateRules($this->context->currentOrFail(), $request->validated());

        return back()->with('success', 'Regras de pagamento salvas.');
    }
}
