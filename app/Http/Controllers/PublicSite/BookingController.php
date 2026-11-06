<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Enums\FulfillmentType;
use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\Tenant;
use App\Services\AppointmentService;
use App\Services\LocationService;
use App\Services\OrderService;
use App\Services\ProfessionalService;
use App\Services\AvailabilityService;
use App\Services\CustomerDeviceService;
use App\Services\FunnelService;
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
        protected CustomerDeviceService $devices,
        protected FunnelService $funnel,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();

        $this->funnel->rememberSource($request, $tenant);

        $services = $this->services->getActive();
        $selected = $request->integer('service')
            ? $services->firstWhere('id', $request->integer('service'))
            : $services->first();

        $available = $tenant->usesLocations() ? $this->locations->getActive() : collect();
        $location = $available->count() === 1 ? $available->first() : null;

        $team = $tenant->usesProfessionals() ? $this->professionals->getActive() : collect();
        $professional = $team->count() === 1 ? $team->first() : null;

        $date = $request->string('date')->toString() ?: now($tenant->timezone)->toDateString();

        $device = $this->devices->recognize($tenant, $request->cookie(CustomerDeviceService::COOKIE));
        $returning = $device ? $this->devices->welcome($tenant, $device) : null;
        $claimPending = $request->session()->has(DeviceController::CLAIM_KEY);

        if ($tenant->sellsProducts()) {
            return Inertia::render('PublicSite/Order', [
                'bookingNotice' => \App\Support\BookingRelease::for($tenant)->notice,
                'products' => $services->map(fn (Service $service) => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'description' => $service->description,
                    'price' => $service->price,
                    'color' => $service->color,
                    'image_url' => $service->image_url,
                    'requires_quote' => $service->requiresQuote(),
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
                'returning' => $returning,
                'claimPending' => $claimPending,
                'promotions' => app(\App\Services\PromotionService::class)->publicPromotions($tenant),
                'hasCoupons' => app(\App\Services\PromotionService::class)->hasCoupons($tenant),
                'clubs' => app(\App\Services\ClubService::class)->publicPlans($tenant),
            ]);
        }

        $homeService = $this->homeService($tenant, $available);

        return Inertia::render('PublicSite/Booking', [
            'bookingNotice' => \App\Support\BookingRelease::for($tenant)->notice,
            'services' => $services->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'price' => $service->price,
                'slots' => $service->slots,
                'color' => $service->color,
                'image_url' => $service->image_url,
                'duration' => $service->slots * $tenant->slot_interval_minutes,
                'requires_quote' => $service->requiresQuote(),
                'class_capacity' => $service->isClass() ? $service->classCapacity() : null,
                'place' => $homeService && ! $service->requiresQuote() ? $service->placeOrDefault()->value : 1,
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
                'photo_url' => $item->photo_url,
                'location_ids' => $item->locations->pluck('id')->all(),
                'service_ids' => $item->services->pluck('id')->all(),
            ])->values(),
            'professionalsEnabled' => $tenant->usesProfessionals() && $team->isNotEmpty(),
            'anyProfessional' => $tenant->allowsAnyProfessional() && $team->count() > 1,
            'calendar' => $this->availability->calendar($tenant, $selected, $location, $professional),
            'selectedService' => $selected?->id,
            'selectedDate' => $date,
            'slots' => $selected ? $this->availability->slotsForService($tenant, $date, $selected, $location, $professional) : [],
            'schedule' => [
                'interval' => $tenant->slot_interval_minutes,
                'min_notice_minutes' => $tenant->min_notice_minutes,
                'max_advance_days' => $tenant->max_advance_days,
            ],
            'returning' => $returning,
            'claimPending' => $claimPending,
            'clubs' => app(\App\Services\ClubService::class)->publicPlans($tenant),
            'promotions' => app(\App\Services\PromotionService::class)->publicPromotions($tenant),
            'hasCoupons' => app(\App\Services\PromotionService::class)->hasCoupons($tenant),
            'homeService' => $homeService,
        ]);
    }

    protected function homeService(Tenant $tenant, $locations): ?array
    {
        if (! $tenant->usesHomeService()) {
            return null;
        }

        $areas = ServiceArea::query()->active()->orderBy('sort_order')->orderBy('name')->get();

        if ($areas->isEmpty()) {
            return null;
        }

        return [
            'areas' => $areas->map(fn (ServiceArea $area) => [
                'id' => $area->id,
                'name' => $area->name,
                'fee' => $area->feeAmount(),
            ])->values(),
            'place_address' => $locations->count() === 1 ? $locations->first()->address : ($locations->isEmpty() ? $tenant->address : null),
        ];
    }

    public function availability(Request $request): JsonResponse
    {
        $tenant = $this->context->currentOrFail();

        $request->validate([
            'service' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'location' => ['nullable', 'integer'],
            'professional' => ['nullable', 'regex:/^(\d+|any)$/'],
            'area' => ['nullable', 'integer'],
        ]);

        $service = Service::active()->find($request->integer('service'));

        if (! $service) {
            return response()->json(['slots' => [], 'calendar' => []]);
        }

        $anyone = $request->input('professional') === 'any' && $tenant->allowsAnyProfessional();

        $location = null;
        $professional = null;

        if ($tenant->usesLocations() && $request->integer('location')) {
            $location = Location::active()->find($request->integer('location'));
        }

        if ($tenant->usesProfessionals() && $request->integer('professional')) {
            $professional = Professional::active()->find($request->integer('professional'));
        }

        $travel = 0;

        if ($request->integer('area') && $tenant->usesHomeService() && $service->placeOrDefault()->allowsHome()) {
            $travel = ServiceArea::active()->find($request->integer('area'))?->travelSlots((int) $tenant->slot_interval_minutes) ?? 0;
        }

        $release = \App\Support\BookingRelease::for($tenant);
        $date = $request->string('date')->toString();
        $closedSlot = fn (array $slot) => ['available' => false, 'reason' => $release->notice] + $slot;

        return response()->json([
            'date' => $date,
            'notice' => $release->notice,
            'slots' => ! $release->allows($date) ? array_map($closedSlot, $this->availability->slotsForService($tenant, $date, $service, $location, null, $travel)) : ($anyone
                ? $this->availability->slotsForAnyProfessional($tenant, $request->string('date')->toString(), $service, $location, $travel)
                : $this->availability->slotsForService($tenant, $request->string('date')->toString(), $service, $location, $professional, $travel)),
            'calendar' => $this->availability->calendar($tenant, $service, $location, $professional, null, $travel, $anyone),
        ]);
    }

    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        abort_if($tenant->sellsProducts(), 404);

        $appointment = app(\App\Services\DepositService::class)->holdIfRequired(
            app(\App\Services\OnlinePaymentService::class)->holdIfRequired($this->appointments->book($tenant, $request->validated()))
        );

        $this->funnel->countDemoBooking($request, $tenant);

        return $this->confirmed($request, $tenant, $appointment, 'Agendamento confirmado!');
    }

    public function storeOrder(StoreOrderRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        $order = app(\App\Services\DepositService::class)->holdIfRequired(
            app(\App\Services\OnlinePaymentService::class)->holdIfRequired($this->orders->place($tenant, $request->validated()))
        );

        return $this->confirmed($request, $tenant, $order, 'Pedido recebido!');
    }

    public function confirmation(string $code): Response
    {
        $this->context->currentOrFail();

        $appointment = $this->appointments->findByCode($code);

        abort_unless($appointment, 404);

        return Inertia::render('PublicSite/Confirmation', [
            'appointment' => $this->appointments->format($appointment),
            'payment' => app(\App\Services\OnlinePaymentService::class)->publicState($appointment),
            'deposit' => app(\App\Services\DepositService::class)->publicState($appointment),
            'canReview' => $this->context->currentOrFail()->usesReviews() && ! $appointment->review()->exists(),
            'remembered' => $this->devices->remembers(
                $this->context->currentOrFail(),
                request()->cookie(CustomerDeviceService::COOKIE),
                $appointment
            ),
        ]);
    }

    protected function confirmed(Request $request, Tenant $tenant, Appointment $appointment, string $message): RedirectResponse
    {
        $response = redirect()
            ->route('booking.confirmation', $appointment->code)
            ->with('success', $message);

        $cookie = $this->devices->rememberBooking($tenant, $appointment, $request->cookie(CustomerDeviceService::COOKIE));

        return $cookie ? $response->withCookie($cookie) : $response;
    }
}
