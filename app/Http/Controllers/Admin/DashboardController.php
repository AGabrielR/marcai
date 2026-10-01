<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Tenant;
use App\Services\FunnelService;
use App\Services\TenantService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected TenantService $tenants,
        protected FunnelService $funnel,
    ) {}

    public function index(): Response
    {
        $recent = Appointment::query()
            ->with(['tenant:id,name,slug', 'service:id,name'])
            ->orderByDesc('created_at')
            ->limit(8)
            ->get()
            ->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'code' => $appointment->code,
                'customer_name' => $appointment->customer_name,
                'scheduled_date' => $appointment->scheduled_date->toDateString(),
                'start_time' => substr($appointment->start_time, 0, 5),
                'tenant' => $appointment->tenant?->name,
                'service' => $appointment->service?->name,
                'status' => [
                    'label' => $appointment->status->label(),
                    'color' => $appointment->status->color(),
                ],
            ]);

        return Inertia::render('Admin/Dashboard', [
            'metrics' => $this->tenants->metrics(),
            'recentAppointments' => $recent,
            'funnel' => fn () => $this->funnel->report(30),
            'topTenants' => Tenant::query()
                ->counted()
                ->withCount(['appointments as appointments_count'])
                ->orderByDesc('appointments_count')
                ->limit(5)
                ->get()
                ->map(fn (Tenant $tenant) => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'active' => $tenant->active,
                    'primary_color' => $tenant->primary_color,
                    'logo_url' => $tenant->logo_url,
                    'appointments_count' => $tenant->appointments_count,
                ]),
        ]);
    }
}
