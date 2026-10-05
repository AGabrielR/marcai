<?php

namespace App\Http\Controllers\Panel;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\AppointmentService;
use App\Services\PaymentService;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use App\Support\WhatsAppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(
        protected PaymentService $payments,
        protected AppointmentService $appointments,
        protected TenantContext $context,
    ) {}

    public function index(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Payments/Index', [
            'pending' => $this->payments->pending($tenant)
                ->map(fn (Appointment $appointment) => $this->appointments->format($appointment) + [
                    'amount_due' => $appointment->amountToCharge(),
                    'whatsapp_charge_url' => WhatsAppMessage::chargeLink($appointment),
                    'charged_at' => BrazilianDate::dateTime($appointment->charged_at),
                ])
                ->values(),
            'summary' => $this->payments->summary($tenant),
            'methods' => PaymentMethod::options(),
            'alerts' => [
                'enabled' => (bool) $tenant->payment_alerts_enabled,
                'hours' => (int) $tenant->payment_alert_hours,
            ],
        ]);
    }

    public function confirm(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['nullable', 'integer', 'in:'.implode(',', PaymentMethod::values())],
            'paid_at' => ['nullable', 'date'],
        ], [
            'payment_method.in' => 'Selecione uma forma de pagamento válida.',
        ]);

        $this->payments->confirm(
            $appointment,
            isset($data['payment_method']) ? PaymentMethod::from((int) $data['payment_method']) : null,
            $data['paid_at'] ?? null
        );

        return back()->with('success', 'Pagamento confirmado.');
    }

    public function undo(Appointment $appointment): RedirectResponse
    {
        $this->payments->undo($appointment);

        return back()->with('success', 'Pagamento desmarcado.');
    }

    public function charged(Appointment $appointment): RedirectResponse
    {
        $this->payments->markCharged($appointment);

        return back()->with('success', 'Cobrança registrada. O pedido continua em aberto até o pagamento.');
    }
}
