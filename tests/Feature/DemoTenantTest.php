<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class DemoTenantTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'active' => true]);
    }

    protected function subscribe($tenant, float $price): void
    {
        $plan = Plan::firstOrCreate(
            ['slug' => 'essencial'],
            ['name' => 'Essencial', 'price' => $price, 'commission' => 20, 'active' => true]
        );

        Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'price' => $price,
            'commission' => 20,
            'status' => SubscriptionStatus::Ativa,
            'started_on' => now()->toDateString(),
        ]);
    }

    public function test_demo_tenant_stays_out_of_the_mrr(): void
    {
        $real = $this->makeTenant(['slug' => 'real', 'name' => 'Real']);
        $demo = $this->makeTenant(['slug' => 'demo', 'name' => 'Demo', 'is_demo' => true]);

        $this->subscribe($real, 100);
        $this->subscribe($demo, 100);

        $summary = app(\App\Services\BillingService::class)->summary();

        $this->assertEquals(100.0, $summary['mrr']);
        $this->assertSame(1, $summary['active']);
    }

    public function test_demo_appointments_stay_out_of_the_platform_report(): void
    {
        $real = $this->makeTenant(['slug' => 'real', 'name' => 'Real']);
        $demo = $this->makeTenant(['slug' => 'demo', 'name' => 'Demo', 'is_demo' => true]);

        $realService = $this->makeService($real);
        $demoService = $this->makeService($demo);

        Appointment::factory()->create([
            'tenant_id' => $real->id,
            'service_id' => $realService->id,
            'scheduled_date' => now()->toDateString(),
        ]);

        Appointment::factory()->count(5)->create([
            'tenant_id' => $demo->id,
            'service_id' => $demoService->id,
            'scheduled_date' => now()->toDateString(),
        ]);

        $report = app(\App\Services\ReportService::class)->forPlatform();
        $daily = collect($report['periods'])->firstWhere('key', 'daily');

        $this->assertSame(1, $daily['appointments']);
        $this->assertCount(1, $report['by_tenant']);
        $this->assertSame('Real', $report['by_tenant'][0]['name']);
    }

    public function test_demo_tenant_still_shows_in_the_client_list(): void
    {
        $this->makeTenant(['slug' => 'demo', 'name' => 'Demo', 'is_demo' => true]);

        $this->actingAs($this->admin())
            ->get('http://localhost/admin/tenants')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tenants.0.is_demo', true));
    }

    public function test_admin_marks_a_tenant_as_demo_on_creation(): void
    {
        $this->actingAs($this->admin())
            ->post('http://localhost/admin/tenants', [
                'name' => 'Salao Demo',
                'slug' => 'salao-demo',
                'mode' => 1,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 30,
                'max_advance_days' => 60,
                'reminder_minutes_before' => 20,
                'active' => true,
                'is_demo' => true,
                'owner_name' => 'Dono Demo',
                'owner_email' => 'demo@exemplo.com.br',
                'owner_password' => 'senha-forte-123',
            ])
            ->assertRedirect();

        $this->assertTrue(\App\Models\Tenant::where('slug', 'salao-demo')->firstOrFail()->is_demo);
    }

    public function test_the_demo_flag_survives_an_edit(): void
    {
        $tenant = $this->makeTenant(['slug' => 'demo', 'name' => 'Demo', 'is_demo' => true]);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/tenants/{$tenant->id}", [
                'name' => 'Demo Renomeado',
                'slug' => 'demo',
                'mode' => 1,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 30,
                'max_advance_days' => 60,
                'reminder_minutes_before' => 20,
                'active' => true,
                'is_demo' => true,
            ])
            ->assertRedirect();

        $this->assertTrue($tenant->refresh()->is_demo);
    }
}
