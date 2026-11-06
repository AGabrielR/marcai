<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Deposit\UpdateDepositSettingsRequest;
use App\Models\Appointment;
use App\Services\DepositService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DepositController extends Controller
{
    public function __construct(
        protected DepositService $deposits,
        protected TenantContext $context,
    ) {}

    public function confirm(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->deposits->confirm($appointment, $request->user());

        return back()->with('success', 'Sinal confirmado. O horário está garantido.');
    }

    public function refuse(Appointment $appointment): RedirectResponse
    {
        $this->deposits->refuse($appointment);

        return back()->with('success', 'Marcado como não recebido. A pessoa vê o aviso e pode mandar outro comprovante.');
    }

    public function proof(Appointment $appointment): StreamedResponse
    {
        abort_unless($appointment->deposit_proof_path && Storage::disk(DepositService::DISK)->exists($appointment->deposit_proof_path), 404);

        return Storage::disk(DepositService::DISK)->response($appointment->deposit_proof_path, 'comprovante-'.$appointment->code, [
            'Content-Type' => $appointment->deposit_proof_mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function settings(UpdateDepositSettingsRequest $request): RedirectResponse
    {
        $this->deposits->updateSettings($this->context->currentOrFail(), $request->validated());

        return back()->with('success', 'Sinal salvo.');
    }
}
