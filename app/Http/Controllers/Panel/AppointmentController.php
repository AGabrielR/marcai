<?php

namespace App\Http\Controllers\Panel;

use App\Enums\AppointmentStatus;
use App\Enums\RecurrenceFrequency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\StorePanelAppointmentRequest;
use App\Http\Requests\Appointment\SwapAppointmentRequest;
use App\Http\Requests\Appointment\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\CustomerService;
use App\Services\LocationService;
use App\Services\ProfessionalService;
use App\Services\RecurrenceService;
use App\Services\ServiceService;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use App\Support\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function __construct(
        protected AppointmentService $appointments,
        protected TenantContext $context,
        protected ServiceService $services,
        protected LocationService $locations,
        protected ProfessionalService $professionals,
        protected RecurrenceService $recurrences,
        protected AvailabilityService $availability,
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'from' => $request->string('from')->toString() ?: null,
            'to' => $request->string('to')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'search' => $request->string('search')->toString() ?: null,
        ];

        $scope = $request->user()->agendaProfessionalId();
        $view = collect($filters)->filter()->isNotEmpty() || $request->filled('abrir')
            ? 'filtrado'
            : ($request->string('periodo')->toString() === 'anteriores' ? 'anteriores' : 'proximos');
        $today = CarbonImmutable::now($this->context->currentOrFail()->timezone)->toDateString();
        $query = match ($view) {
            'proximos' => ['from' => $today],
            'anteriores' => ['to' => CarbonImmutable::parse($today)->subDay()->toDateString()],
            default => [],
        };
        $appointments = $this->appointments->getAll(
            array_merge($filters, $query, $scope === null ? [] : ['professional_id' => $scope])
        );

        return Inertia::render('Panel/Appointments/Index', [
            'appointments' => $this->appointments->formatCollectionForPanel($view === 'anteriores' ? $appointments->reverse()->values() : $appointments),
            'filters' => $filters,
            'view' => $view,
            'statuses' => AppointmentStatus::options(),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        if ($tenant->sellsProducts()) {
            return redirect()->route('panel.orders.create');
        }
        $scope = $request->user()->agendaProfessionalId();
        $homeAreas = $tenant->usesHomeService() ? ServiceArea::query()->active()->orderBy('sort_order')->orderBy('name')->get() : collect();

        return Inertia::render('Panel/Appointments/Create', [
            'services' => $this->services->getActive()->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'price' => $service->price,
                'slots' => $service->slots,
                'color' => $service->color,
                'duration' => $service->slots * $tenant->slot_interval_minutes,
                'class_capacity' => $service->isClass() ? $service->classCapacity() : null,
                'place' => $homeAreas->isNotEmpty() && ! $service->requiresQuote() ? $service->placeOrDefault()->value : 1,
            ])->values(),
            'homeAreas' => $homeAreas->map(fn (ServiceArea $area) => [
                'id' => $area->id,
                'name' => $area->name,
                'travel_minutes' => $area->travel_minutes,
                'fee' => $area->feeAmount(),
            ])->values(),
            'locations' => $tenant->usesLocations()
                ? $this->locations->getActive()->map(fn (Location $location) => [
                    'id' => $location->id,
                    'name' => $location->name,
                ])->values()
                : [],
            'professionals' => $tenant->usesProfessionals()
                ? $this->professionals->getActive()
                    ->when($scope !== null, fn ($team) => $team->where('id', $scope))
                    ->map(fn (Professional $professional) => [
                        'id' => $professional->id,
                        'name' => $professional->name,
                        'role' => $professional->role,
                        'color' => $professional->color,
                        'location_id' => $professional->location_id,
                    ])->values()
                : [],
            'frequencies' => RecurrenceFrequency::options(),
            'today' => now($tenant->timezone)->toDateString(),
        ]);
    }

    public function store(StorePanelAppointmentRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        abort_if($tenant->sellsProducts(), 404);

        $result = $this->recurrences->create($tenant, $this->withinAgenda($request, $request->validated()));

        $created = count($result['created']);
        $skipped = count($result['skipped']);

        $message = $created === 1
            ? 'Agendamento criado com sucesso.'
            : "{$created} agendamentos criados com sucesso.";

        if ($skipped > 0) {
            $message .= " {$skipped} data(s) foram puladas por conflito de horário.";
        }

        return redirect()
            ->route('panel.appointments.index')
            ->with('success', $message);
    }

    public function availability(Request $request): JsonResponse
    {
        $tenant = $this->context->currentOrFail();

        $request->validate([
            'service' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'location' => ['nullable', 'integer'],
            'professional' => ['nullable', 'integer'],
            'area' => ['nullable', 'integer'],
        ]);

        $service = Service::active()->find($request->integer('service'));

        if (! $service) {
            return response()->json(['slots' => []]);
        }

        $travel = $request->integer('area') && $tenant->usesHomeService() && $service->placeOrDefault()->allowsHome()
            ? (ServiceArea::active()->find($request->integer('area'))?->travelSlots((int) $tenant->slot_interval_minutes) ?? 0)
            : 0;

        $location = $tenant->usesLocations() && $request->integer('location')
            ? Location::active()->find($request->integer('location'))
            : null;

        $professionalId = $request->user()->agendaProfessionalId() ?? $request->integer('professional');

        $professional = $tenant->usesProfessionals() && $professionalId
            ? Professional::active()->find($professionalId)
            : null;

        return response()->json([
            'slots' => $professional === null && $tenant->usesProfessionals()
                ? $this->availability->slotsForAnyProfessional($tenant, $request->string('date')->toString(), $service, $location, $travel)
                : $this->availability->slotsForService(
                    $tenant,
                    $request->string('date')->toString(),
                    $service,
                    $location,
                    $professional,
                    $travel
                ),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $tenant = $this->context->currentOrFail();

        $request->validate([
            'service_id' => ['required', 'integer'],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'frequency' => ['required', 'integer'],
            'occurrences' => ['required', 'integer', 'min:1', 'max:52'],
            'location_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'at_home' => ['nullable', 'boolean'],
            'service_area_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'dates' => $this->recurrences->preview($tenant, $this->withinAgenda($request, $request->all())),
        ]);
    }

    public function destroySeries(Request $request, AppointmentSeries $series): RedirectResponse
    {
        $this->guardAgenda($request, $series->professional_id);

        $removed = $this->recurrences->delete($series);

        return back()->with('success', "Recorrência cancelada. {$removed} agendamento(s) futuros removidos.");
    }

    public function reschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->guardAgenda($request, $appointment->professional_id);

        $data = $request->validate([
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'location_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
        ], [
            'scheduled_date.required' => 'Escolha a nova data.',
            'start_time.required' => 'Escolha o novo horário.',
        ]);

        $this->appointments->reschedule($appointment, $this->withinAgenda($request, $data));

        return back()->with('success', 'Agendamento remarcado. Avise o cliente pelo WhatsApp.');
    }

    public function swapCandidates(Request $request, Appointment $appointment): JsonResponse
    {
        $this->guardAgenda($request, $appointment->professional_id);

        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json([
            'appointments' => $this->appointments
                ->swapCandidates($appointment, $data['date'], $request->user()->agendaProfessionalId())
                ->map(fn (Appointment $other) => [
                    'id' => $other->id,
                    'start_time' => substr($other->start_time, 0, 5),
                    'customer_name' => $other->customer_name,
                    'service' => $other->service?->name,
                    'professional' => $other->professional?->name,
                ])
                ->values(),
        ]);
    }

    public function swap(SwapAppointmentRequest $request, Appointment $appointment): JsonResponse
    {
        $this->guardAgenda($request, $appointment->professional_id);

        $other = Appointment::query()->findOrFail($request->integer('with'));

        $this->guardAgenda($request, $other->professional_id);

        $swapped = $this->appointments->swap($appointment, $other, $request->boolean('keep_status'));

        return response()->json([
            'appointments' => collect($swapped)->map(fn (Appointment $item) => [
                'id' => $item->id,
                'customer_name' => $item->customer_name,
                'when' => BrazilianDate::date($item->scheduled_date).' às '.substr($item->start_time, 0, 5),
                'whatsapp_url' => WhatsAppMessage::linkFor($item),
            ])->values(),
        ]);
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->guardAgenda($request, $appointment->professional_id);

        $data = $request->validated();
        $data['status'] = AppointmentStatus::from((int) $data['status']);

        $this->appointments->update($appointment, $data);

        return back()->with('success', 'Agendamento atualizado com sucesso.');
    }

    public function destroy(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->guardAgenda($request, $appointment->professional_id);

        $this->appointments->delete($appointment);

        return back()->with('success', 'Agendamento removido com sucesso.');
    }

    public function familyByPhone(Request $request, CustomerService $customers): JsonResponse
    {
        $data = $request->validate(['telefone' => ['required', 'string', 'max:30']]);
        $holder = $customers->holderByPhone($this->context->currentOrFail(), $data['telefone']);

        return response()->json([
            'members' => $holder ? $customers->members($holder) : [],
        ]);
    }

    public function family(Request $request, Appointment $appointment, CustomerService $customers): JsonResponse
    {
        $this->guardAgenda($request, $appointment->professional_id);

        $customer = $appointment->customer_id
            ? \App\Models\Customer::query()->find($appointment->customer_id)
            : null;

        return response()->json([
            'customer_id' => $appointment->customer_id,
            'unsure' => (bool) $appointment->customer_unsure,
            'typed' => $appointment->customer_name,
            'members' => $customer ? $customers->members($customer) : [],
        ]);
    }

    public function assignCustomer(Request $request, Appointment $appointment, CustomerService $customers): RedirectResponse
    {
        $this->guardAgenda($request, $appointment->professional_id);

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'new' => ['nullable', 'boolean'],
        ]);

        abort_if(empty($data['customer_id']) && empty($data['new']), 422);

        $customers->reassign($appointment, empty($data['new']) ? (int) $data['customer_id'] : null);

        return back()->with('success', 'Atendimento atualizado.');
    }

    protected function guardAgenda(Request $request, ?int $professionalId): void
    {
        abort_unless($request->user()->canAccessAppointment($professionalId), 403);
    }

    protected function withinAgenda(Request $request, array $data): array
    {
        $scope = $request->user()->agendaProfessionalId();

        return $scope === null ? $data : array_merge($data, ['professional_id' => $scope]);
    }
}
