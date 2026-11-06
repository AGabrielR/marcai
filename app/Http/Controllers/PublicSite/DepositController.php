<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Requests\Deposit\SendDepositReceiptRequest;
use App\Services\AppointmentService;
use App\Services\DepositService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;

class DepositController extends Controller
{
    public function __construct(
        protected AppointmentService $appointments,
        protected DepositService $deposits,
        protected TenantContext $context,
    ) {}

    public function receipt(SendDepositReceiptRequest $request, string $code): RedirectResponse
    {
        $this->context->currentOrFail();
        $appointment = $this->appointments->findByCode($code);

        abort_unless($appointment, 404);

        $this->deposits->sendReceipt($appointment, $request->file('receipt'));

        return back()->with('success', 'Comprovante enviado. Agora é só aguardar a confirmação.');
    }
}
