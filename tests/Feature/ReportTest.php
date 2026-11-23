<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ReportTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function appointment($tenant, string $date, AppointmentStatus $status, float $price): Appointment
    {
        return Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'scheduled_date' => $date,
            'status' => $status,
            'price' => $price,
        ]);
    }

    public function test_daily_totals_count_only_today(): void
    {
        $tenant = $this->makeTenant();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        $yesterday = CarbonImmutable::now($tenant->timezone)->subDay()->toDateString();

        $this->appointment($tenant, $today, AppointmentStatus::Concluido, 100);
        $this->appointment($tenant, $today, AppointmentStatus::Cancelado, 50);
        $this->appointment($tenant, $yesterday, AppointmentStatus::Concluido, 999);

        $daily = app(ReportService::class)->forTenant($tenant, 'hoje')['summary'];

        $this->assertSame(1, $daily['appointments']);
        $this->assertSame(1, $daily['cancellations']);
        $this->assertSame(100.0, $daily['revenue']);
    }

    public function test_revenue_counts_concluded_and_expected_counts_booked(): void
    {
        $tenant = $this->makeTenant();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $this->appointment($tenant, $today, AppointmentStatus::Concluido, 80);
        $this->appointment($tenant, $today, AppointmentStatus::Confirmado, 40);
        $this->appointment($tenant, $today, AppointmentStatus::Cancelado, 500);

        $daily = app(ReportService::class)->forTenant($tenant, 'hoje')['summary'];

        $this->assertSame(80.0, $daily['revenue']);
        $this->assertSame(120.0, $daily['expected']);
        $this->assertSame(2, $daily['appointments']);
    }

    public function test_weekly_window_covers_the_last_seven_days(): void
    {
        $tenant = $this->makeTenant();
        $inside = CarbonImmutable::now($tenant->timezone)->subDays(6)->toDateString();
        $outside = CarbonImmutable::now($tenant->timezone)->subDays(7)->toDateString();

        $this->appointment($tenant, $inside, AppointmentStatus::Concluido, 30);
        $this->appointment($tenant, $outside, AppointmentStatus::Concluido, 70);

        $weekly = app(ReportService::class)->forTenant($tenant, '7-dias')['summary'];

        $this->assertSame(1, $weekly['appointments']);
        $this->assertSame(30.0, $weekly['revenue']);
    }

    public function test_reports_never_mix_tenants(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $this->appointment($tenant, $today, AppointmentStatus::Concluido, 100);
        $this->appointment($other, $today, AppointmentStatus::Concluido, 900);

        $daily = app(ReportService::class)->forTenant($tenant, 'hoje')['summary'];

        $this->assertSame(100.0, $daily['revenue']);
    }

    public function test_platform_report_groups_by_tenant(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $this->appointment($tenant, $today, AppointmentStatus::Concluido, 100);
        $this->appointment($other, $today, AppointmentStatus::Concluido, 900);

        $report = app(ReportService::class)->forPlatform();
        $daily = collect($report['periods'])->firstWhere('key', 'daily');

        $this->assertSame(1000.0, $daily['revenue']);
        $this->assertCount(2, $report['by_tenant']);

        $rows = collect($report['by_tenant'])->keyBy('slug');
        $this->assertSame(100.0, $rows[$tenant->slug]['daily']['revenue']);
        $this->assertSame(900.0, $rows['manicure']['daily']['revenue']);
    }

    public function test_owner_sees_the_panel_report(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/relatorios'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Reports/Index')
                ->where('report.period', 'mes')
                ->has('report.options', 4)
                ->has('report.series', CarbonImmutable::now($tenant->timezone)->daysInMonth));
    }

    public function test_the_panel_report_compares_and_breaks_down_the_period(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $today = CarbonImmutable::now($tenant->timezone);

        $this->appointment($tenant, $today->subDays(1)->toDateString(), AppointmentStatus::Concluido, 100);
        $this->appointment($tenant, $today->subDays(2)->toDateString(), AppointmentStatus::Concluido, 60);
        $this->appointment($tenant, $today->subDays(3)->toDateString(), AppointmentStatus::Cancelado, 40);
        $this->appointment($tenant, $today->subDays(9)->toDateString(), AppointmentStatus::Concluido, 80);

        $report = app(ReportService::class)->forTenant($tenant, '7-dias');

        $this->assertSame(160.0, $report['summary']['revenue']);
        $this->assertSame(80.0, $report['summary']['average_ticket']);
        $this->assertSame(33, $report['summary']['cancel_rate']);
        $this->assertSame(80.0, $report['previous']['revenue']);
        $this->assertCount(7, $report['series']);
        $this->assertSame(160.0, collect($report['by_item'])->sum('revenue'));
        $this->assertSame(2, collect($report['by_item'])->sum('count'));
        $this->assertSame('Não informado', $report['by_method'][0]['label']);
        $this->assertNotEmpty($report['by_professional']);
        $this->assertSame([], app(ReportService::class)->forTenant($tenant, 'hoje')['series']);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/relatorios?periodo=qualquer'))
            ->assertSessionHasErrors('periodo');
    }

    public function test_admin_sees_the_platform_report(): void
    {
        $this->makeTenant();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('http://localhost/admin/relatorios')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Reports')
                ->has('report.by_tenant', 1));
    }

    public function test_tenant_owner_cannot_reach_the_admin_report(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/admin/relatorios'))
            ->assertNotFound();
    }
}
