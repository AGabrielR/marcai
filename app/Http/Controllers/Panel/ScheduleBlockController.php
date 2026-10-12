<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\ScheduleBlock\StoreScheduleBlockRequest;
use App\Http\Requests\ScheduleBlock\UpdateScheduleBlockRequest;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Services\AppointmentService;
use App\Services\LocationService;
use App\Services\ProfessionalService;
use App\Services\ScheduleBlockService;
use App\Support\TenantContext;
use App\Support\WhatsAppMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleBlockController extends Controller
{
    public function __construct(
        protected ScheduleBlockService $blocks,
        protected AppointmentService $appointments,
        protected LocationService $locations,
        protected ProfessionalService $professionals,
        protected TenantContext $context,
    ) {}

    public function index(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/ScheduleBlocks/Index', [
            'blocks' => $this->blocks->getAll()->map(fn (ScheduleBlock $block) => $this->format($block)),
            'summary' => $this->blocks->summary($tenant),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Panel/ScheduleBlocks/Create', $this->formOptions());
    }

    public function store(StoreScheduleBlockRequest $request): RedirectResponse
    {
        $block = $this->blocks->create($request->validated());
        $conflicts = $this->blocks->conflictsFor($block)->count();

        return redirect()
            ->route('panel.blocks.show', $block)
            ->with('success', $conflicts === 0
                ? 'Período fechado com sucesso. Nenhum agendamento foi afetado.'
                : "Período fechado. {$conflicts} agendamento(s) precisam ser remarcados ou cancelados.");
    }

    public function show(ScheduleBlock $block): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/ScheduleBlocks/Show', [
            'block' => $this->format($block),
            'conflicts' => $this->blocks->conflictsFor($block)
                ->map(fn (Appointment $appointment) => $this->appointments->format($appointment) + [
                    'whatsapp_cancel_url' => WhatsAppMessage::cancellationLink($appointment, $block->reason),
                ])
                ->values(),
            'professionals' => $tenant->usesProfessionals()
                ? $this->professionals->getActive()->map(fn (Professional $item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                ])->values()
                : [],
        ]);
    }

    public function edit(ScheduleBlock $block): Response
    {
        return Inertia::render('Panel/ScheduleBlocks/Edit', $this->formOptions() + [
            'block' => $this->format($block),
        ]);
    }

    public function update(UpdateScheduleBlockRequest $request, ScheduleBlock $block): RedirectResponse
    {
        $this->blocks->update($block, $request->validated());

        return redirect()
            ->route('panel.blocks.show', $block)
            ->with('success', 'Período atualizado com sucesso.');
    }

    public function destroy(ScheduleBlock $block): RedirectResponse
    {
        $this->blocks->delete($block);

        return redirect()
            ->route('panel.blocks.index')
            ->with('success', 'Período reaberto. Os horários voltaram a ficar disponíveis.');
    }

    public function preview(Request $request): JsonResponse
    {
        $tenant = $this->context->currentOrFail();

        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'all_day' => ['boolean'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i'],
            'location_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
        ]);

        $conflicts = $this->blocks->conflicts($tenant, $data);

        return response()->json([
            'total' => $conflicts->count(),
            'appointments' => $conflicts->take(20)->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'customer_name' => $appointment->customer_name,
                'service' => $appointment->service?->name,
                'scheduled_date' => $appointment->scheduled_date->format('d/m/Y'),
                'start_time' => substr($appointment->start_time, 0, 5),
                'professional' => $appointment->professional?->name,
                'location' => $appointment->location?->name,
            ])->values(),
        ]);
    }

    protected function formOptions(): array
    {
        $tenant = $this->context->currentOrFail();
        $logins = \App\Models\User::query()
            ->where('tenant_id', $tenant->id)
            ->where('active', true)
            ->whereNotNull('professional_id')
            ->pluck('professional_id')
            ->all();

        return [
            'locations' => $tenant->usesLocations()
                ? $this->locations->getActive()->map(fn (Location $item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                ])->values()
                : [],
            'professionals' => $tenant->usesProfessionals()
                ? $this->professionals->getActive()->map(fn (Professional $item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'has_login' => in_array($item->id, $logins, true),
                ])->values()
                : [],
        ];
    }

    protected function format(ScheduleBlock $block): array
    {
        return [
            'id' => $block->id,
            'reason' => $block->reason,
            'starts_on' => $block->starts_on->toDateString(),
            'ends_on' => $block->ends_on->toDateString(),
            'all_day' => $block->isAllDay(),
            'starts_at' => $block->isAllDay() ? null : $block->windowStart(),
            'ends_at' => $block->isAllDay() ? null : $block->windowEnd(),
            'location_id' => $block->location_id,
            'location' => $block->location?->name,
            'professional_id' => $block->professional_id,
            'professional' => $block->professional?->name,
            'pauses_access' => (bool) $block->pauses_access,
            'days' => $block->starts_on->diffInDays($block->ends_on) + 1,
            'conflicts_count' => $this->blocks->conflictsFor($block)->count(),
        ];
    }
}
