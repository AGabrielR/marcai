<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Professional;
use App\Services\AppointmentService;
use App\Services\LocationService;
use App\Services\OnboardingService;
use App\Services\ProfessionalService;
use App\Services\ReportService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected AppointmentService $appointments,
        protected LocationService $locations,
        protected ProfessionalService $professionals,
        protected OnboardingService $onboarding,
        protected ReportService $reports,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();

        $date = $request->string('date')->toString()
            ?: CarbonImmutable::now($tenant->timezone)->toDateString();

        $day = CarbonImmutable::parse($date, $tenant->timezone);

        $available = $tenant->usesLocations() ? $this->locations->getActive() : collect();
        $location = null;

        if ($available->isNotEmpty()) {
            $location = $request->integer('location')
                ? $available->firstWhere('id', $request->integer('location'))
                : $available->first();
        }

        $scope = $request->user()->agendaProfessionalId();

        $team = match (true) {
            $scope !== null => collect([$request->user()->professional ?? abort(403)]),
            $tenant->usesProfessionals() => $this->professionals->getActive($location?->id),
            default => collect(),
        };

        $professional = null;

        if ($scope !== null) {
            $professional = $team->first();
        } elseif ($team->isNotEmpty()) {
            $professional = $request->integer('professional')
                ? $team->firstWhere('id', $request->integer('professional'))
                : $team->first();
        }

        return Inertia::render('Panel/Dashboard', [
            'locations' => $available->map(fn (Location $item) => [
                'id' => $item->id,
                'name' => $item->name,
            ])->values(),
            'selectedLocation' => $location?->id,
            'professionals' => $team->map(fn (Professional $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'color' => $item->color,
                'photo_url' => $item->photo_url,
            ])->values(),
            'selectedProfessional' => $professional?->id,
            'agenda' => $this->appointments->agendaForDate($tenant, $day->toDateString(), $location, $professional),
            'metrics' => $this->appointments->metrics($tenant, $scope),
            'onboarding' => fn () => $request->user()->isStaff() ? null : $this->onboarding->forPanel($tenant, $request->user()),
            'weekSummary' => fn () => $request->user()->isStaff() ? null : $this->reports->weekSummary($tenant),
            'navigation' => [
                'current' => $day->toDateString(),
                'previous' => $day->subDay()->toDateString(),
                'next' => $day->addDay()->toDateString(),
                'today' => CarbonImmutable::now($tenant->timezone)->toDateString(),
            ],
            'week' => collect(range(0, 6))->map(function (int $offset) use ($day) {
                $current = $day->startOfWeek(CarbonImmutable::SUNDAY)->addDays($offset);

                return [
                    'date' => $current->toDateString(),
                    'weekday' => $current->dayOfWeek,
                    'day' => $current->format('d'),
                ];
            }),
        ]);
    }
}
