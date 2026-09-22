<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Requests\Review\StoreReviewRequest;
use App\Services\AppointmentService;
use App\Services\ReviewService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected AppointmentService $appointments,
        protected ReviewService $reviews,
    ) {}

    public function create(string $code): Response
    {
        $tenant = $this->context->currentOrFail();

        abort_unless($tenant->usesReviews(), 404);

        $appointment = $this->appointments->findByCode($code);

        abort_unless($appointment, 404);

        return Inertia::render('PublicSite/Review', [
            'appointment' => $this->appointments->format($appointment),
            'alreadySent' => $appointment->review()->exists(),
        ]);
    }

    public function store(StoreReviewRequest $request, string $code): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        abort_unless($tenant->usesReviews(), 404);

        $appointment = $this->appointments->findByCode($code);

        abort_unless($appointment, 404);

        if ($appointment->review()->exists()) {
            return redirect()
                ->route('booking.confirmation', $code)
                ->with('error', 'Este agendamento já foi avaliado.');
        }

        $this->reviews->createFromCustomer($appointment, $request->validated());

        return redirect()
            ->route('booking.confirmation', $code)
            ->with('success', 'Obrigado pela avaliação!');
    }
}
