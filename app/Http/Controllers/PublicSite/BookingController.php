<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Enums\FulfillmentType;
use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Services\AppointmentService;
use App\Services\LocationService;
use App\Services\OrderService;
use App\Services\ProfessionalService;
use App\Services\AvailabilityService;
use App\Services\ServiceService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected ServiceService $services,
        protected LocationService $locations,
        protected ProfessionalService $professionals,
        protected AvailabilityService $availability,
        protected AppointmentService $appointments,
        protected OrderService $orders,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();

        $services = $this->services->getActive();
        $selected = $request->integer('service')
            ? $services->firstWhere('id', $request->integer('service'))
            : $services->first();

        $available = $tenant->usesLocations() ? $this->locations->getActive() : collect();
        $location = $available->count() === 1 ? $available->first() : null;

        $team = $tenant->usesProfessionals() ? $this->professionals->getActive() : collect();
        $professional = $team->count() === 1 ? $team->first() : null;

        $date = $request->string('date')->toString() ?: now($tenant->timezone)->toDateString();

        if ($tenant->sellsProducts()) {
            return Inertia::render('PublicSite/Order', [
                'products' => $services->map(fn (Service $service) => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'description' => $service->description,
                    'price' => $service->price,
                    'color' => $service->color,
                    'image_url' => $service->image_url,
                ])->values(),
                'locations' => $available->map(fn (Location $item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'address' => $item->address,
                    'reference' => $item->reference,
                ])->values(),
                'locationsEnabled' => $tenant->usesLocations() && $available->isNotEmpty(),
                'fulfillments' => collect(FulfillmentType::options())
                    ->reject(fn (array $option) => $option['value'] === FulfillmentType::Entrega->value && ! $tenant->usesDelivery())
                    ->values(),
                'deliveryFee' => $tenant->usesDelivery() ? (float) ($tenant->delivery_fee ?? 0) : null,
                'calendar' => $this->availability->calendar($tenant, $selected, $location),
                'selectedDate' => $date,
                'slots' => $selected ? $this->availability->slotsForService($tenant, $date, $selected, $location) : [],
                'schedule' => [
                    'interval' => $tenant->slot_interval_minutes,
                    'min_notice_minutes' => $tenant->min_notice_minutes,
                    'max_advance_days' => $tenant->max_advance_days,
                ],
            ]);
        }

        return Inertia::render('PublicSite/Booking', [
            'services' => $services->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'price' => $service->price,
                'slots' => $service->slots,
                'color' => $service->color,
                'image_url' => $service->image_url,
                'duration' => $service->slots * $tenant->slot_interval_minutes,
            ])->values(),
            'locations' => $available->map(fn (Location $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'address' => $item->address,
                'reference' => $item->reference,
            ])->values(),
            'locationsEnabled' => $tenant->usesLocations() && $available->isNotEmpty(),
            'professionals' => $team->map(fn (Professional $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'role' => $item->role,
                'color' => $item->color,
                'location_ids' => $item->locations->pluck('id')->all(),
                'service_ids' => $item->services->pluck('id')->all(),
            ])->values(),
            'professionalsEnabled' => $tenant->usesProfessionals() && $team->isNotEmpty(),
            'calendar' => $this->availability->calendar($tenant, $selected, $location, $professional),
            'selectedService' => $selected?->id,
            'selectedDate' => $date,
            'slots' => $selected ? $this->availability->slotsForService($tenant, $date, $selected, $location, $professional) : [],
            'schedule' => [
                'interval' => $tenant->slot_interval_minutes,
                'min_notice_minutes' => $tenant->min_notice_minutes,
                'max_advance_days' => $tenant->max_advance_days,
            ],
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $tenant = $this->context->currentOrFail();

        $request->validate([
            'service' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'location' => ['nullable', 'integer'],
            'professional' => ['nullable', 'integer'],
        ]);

        $service = Service::active()->find($request->integer('service'));

        if (! $service) {
            return response()->json(['slots' => [], 'calendar' => []]);
        }

        $location = null;
        $professional = null;

        if ($tenant->usesLocations() && $request->integer('location')) {
            $location = Location::active()->find($request->integer('location'));
        }

        if ($tenant->usesProfessionals() && $request->integer('professional')) {
            $professional = Professional::active()->find($request->integer('professional'));
        }

        return response()->json([
            'date' => $request->string('date')->toString(),
            'slots' => $this->availability->slotsForService($tenant, $request->string('date')->toString(), $service, $location, $professional),
            'calendar' => $this->availability->calendar($tenant, $service, $location, $professional),
        ]);
    }

    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        abort_if($this->context->currentOrFail()->sellsProducts(), 404);

        $appointment = $this->appointments->create($request->validated());

        return redirect()
            ->route('booking.confirmation', $appointment->code)
            ->with('success', 'Agendamento confirmado!');
    }

    public function storeOrder(StoreOrderRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        $order = $this->orders->place($tenant, $request->validated());

        return redirect()
            ->route('booking.confirmation', $order->code)
            ->with('success', 'Pedido recebido!');
    }

    public function confirmation(string $code): Response
    {
        $this->context->currentOrFail();

        $appointment = $this->appointments->findByCode($code);

        abort_unless($appointment, 404);

        return Inertia::render('PublicSite/Confirmation', [
            'appointment' => $this->appointments->format($appointment),
            'canReview' => $this->context->currentOrFail()->usesReviews() && ! $appointment->review()->exists(),
        ]);
    }
}
