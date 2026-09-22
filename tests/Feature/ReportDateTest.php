<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ReportDateTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_panel_report_periods_carry_a_brazilian_label(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/relatorios'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.periods.0.from_label', fn ($v) => (bool) preg_match('#^\d{2}/\d{2}/\d{4}$#', $v))
                ->where('report.periods.2.to_label', fn ($v) => (bool) preg_match('#^\d{2}/\d{2}/\d{4}$#', $v))
                ->where('report.periods.0.from', fn ($v) => (bool) preg_match('#^\d{4}-\d{2}-\d{2}$#', $v)));
    }

    public function test_chart_days_carry_the_full_date_for_the_tooltip(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/relatorios'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.daily_series.0.label_full', fn ($v) => (bool) preg_match('#^\d{2}/\d{2}/\d{4}$#', $v))
                ->where('report.daily_series.0.label', fn ($v) => (bool) preg_match('#^\d{2}/\d{2}$#', $v)));
    }

    public function test_admin_report_periods_carry_a_brazilian_label(): void
    {
        $admin = \App\Models\User::factory()->create([
            'role' => \App\Enums\UserRole::Admin,
            'active' => true,
        ]);

        $this->actingAs($admin)
            ->get('http://localhost/admin/relatorios')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.periods.1.from_label', fn ($v) => (bool) preg_match('#^\d{2}/\d{2}/\d{4}$#', $v)));
    }
}
