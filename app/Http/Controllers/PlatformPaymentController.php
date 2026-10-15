<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentGatewayException;
use App\Services\PlatformPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PlatformPaymentController extends Controller
{
    public function __construct(protected PlatformPaymentService $payments) {}

    public function show(string $token): Response
    {
        $charge = $this->payments->refresh($this->payments->findByToken($token));

        return Inertia::render('Central/PlatformCharge', [
            'charge' => $this->payments->format($charge),
            'payment' => $this->payments->state($charge),
            'online' => $this->payments->enabled(),
        ]);
    }

    public function pix(string $token): JsonResponse
    {
        $charge = $this->payments->findByToken($token);

        try {
            $charge = $this->payments->startPix($charge);
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['payment' => $this->payments->state($charge)]);
    }

    public function card(string $token): SymfonyResponse
    {
        $charge = $this->payments->findByToken($token);

        try {
            return Inertia::location($this->payments->startCard($charge));
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['card' => $exception->getMessage()]);
        }
    }

    public function autoRenew(string $token): SymfonyResponse
    {
        $charge = $this->payments->findByToken($token);

        try {
            return Inertia::location($this->payments->startAutoRenew($charge));
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['card' => $exception->getMessage()]);
        }
    }

    public function status(string $token): JsonResponse
    {
        $charge = $this->payments->refresh($this->payments->findByToken($token));

        return response()->json(['payment' => $this->payments->state($charge)]);
    }

    public function notify(Request $request): HttpResponse
    {
        $id = (string) ($request->query('data_id') ?? $request->query('data.id') ?? $request->input('data.id') ?? $request->query('id') ?? '');
        $type = (string) ($request->query('type') ?? $request->input('type') ?? $request->query('topic') ?? 'order');

        if ($id !== '' && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) && (str_contains($type, 'order') || str_contains($type, 'payment') || str_contains($type, 'preapproval'))) {
            $this->payments->notified($type, $id, $request->header('x-signature'), $request->header('x-request-id'));
        } else {
            Log::channel('payments')->info('platform.notification.discarded', ['type' => \Illuminate\Support\Str::limit($type, 40), 'has_id' => $id !== '']);
        }

        return response('ok');
    }
}
