<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Services\AppointmentService;
use App\Services\OnlinePaymentService;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class OnlinePaymentController extends Controller
{
    public function __construct(
        protected OnlinePaymentService $payments,
        protected AppointmentService $appointments,
        protected TenantContext $context,
    ) {}

    public function start(string $code): JsonResponse
    {
        $appointment = $this->appointment($code);
        $this->payments->startForAppointment($appointment);

        return response()->json(['payment' => $this->payments->publicState($appointment->refresh())]);
    }

    public function status(string $code): JsonResponse
    {
        $appointment = $this->appointment($code);
        $this->payments->refresh($appointment);

        return response()->json([
            'payment' => $this->payments->publicState($appointment),
            'status' => ['value' => $appointment->refresh()->status->value, 'label' => $appointment->status->label()],
        ]);
    }

    public function notify(Request $request): HttpResponse
    {
        $tenant = $this->context->currentOrFail();
        $id = (string) ($request->query('data_id') ?? $request->query('data.id') ?? $request->input('data.id') ?? $request->query('id') ?? '');
        $type = (string) ($request->query('type') ?? $request->input('type') ?? $request->query('topic') ?? 'order');

        if ($id !== '' && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) && (str_contains($type, 'order') || str_contains($type, 'payment'))) {
            $this->payments->notified($tenant, $id, $request->header('x-signature'), $request->header('x-request-id'));
        } else {
            \Illuminate\Support\Facades\Log::channel('payments')->info('notification.discarded', [
                'tenant' => $tenant->id,
                'type' => \Illuminate\Support\Str::limit($type, 40),
                'has_id' => $id !== '',
            ]);
        }

        return response('ok');
    }

    public function clubCharge(string $token): Response
    {
        $charge = $this->charge($token);
        $membership = $charge->membership;
        $customer = $membership?->customer;

        return Inertia::render('PublicSite/ClubCharge', [
            'charge' => [
                'token' => $token,
                'first_name' => strtok(trim((string) $customer?->name), ' ') ?: null,
                'plan' => $membership?->plan?->name ?? 'Assinatura',
                'period' => BrazilianDate::date($charge->period_start).' a '.BrazilianDate::date($charge->period_end),
                'amount' => (float) $charge->amount,
            ],
            'payment' => $this->payments->clubChargeState($charge),
        ]);
    }

    public function clubStart(string $token): JsonResponse
    {
        $charge = $this->charge($token);
        $this->payments->startForClubCharge($charge);

        return response()->json(['payment' => $this->payments->clubChargeState($charge->refresh())]);
    }

    public function clubStatus(string $token): JsonResponse
    {
        $charge = $this->charge($token);
        $this->payments->refresh($charge);

        return response()->json(['payment' => $this->payments->clubChargeState($charge)]);
    }

    public function quoteStart(string $code): JsonResponse
    {
        $quote = $this->quote($code);
        $this->payments->startForQuote($quote);

        return response()->json(['payment' => $this->payments->quoteState($quote->refresh())]);
    }

    public function quoteStatus(string $code): JsonResponse
    {
        $quote = $this->quote($code);
        $this->payments->refresh($quote);

        return response()->json(['payment' => $this->payments->quoteState($quote)]);
    }

    protected function quote(string $code): \App\Models\QuoteRequest
    {
        $quote = app(\App\Services\QuoteService::class)->findByCode($this->context->currentOrFail(), $code);

        abort_unless($quote, 404);

        return $quote;
    }

    protected function appointment(string $code): Appointment
    {
        $this->context->currentOrFail();
        $appointment = $this->appointments->findByCode($code);

        abort_unless($appointment, 404);

        return $appointment->load('tenant');
    }

    protected function charge(string $token): ClubCharge
    {
        $tenant = $this->context->currentOrFail();

        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token) && $this->payments->connected($tenant), 404);

        $charge = $this->payments->findClubCharge($tenant, $token);

        abort_unless($charge, 404);

        return $charge;
    }
}
