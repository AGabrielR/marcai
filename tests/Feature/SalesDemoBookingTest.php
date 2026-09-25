<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class SalesDemoBookingTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_the_landing_hides_the_section_when_there_is_no_sales_agenda(): void
    {
        config(['app.sales_slug' => 'apresentacao']);

        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('demoUrl', null));
    }

    public function test_the_landing_points_to_the_sales_agenda(): void
    {
        config(['app.sales_slug' => 'apresentacao']);
        $tenant = $this->makeTenant(['slug' => 'apresentacao', 'active' => true, 'is_demo' => true]);

        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('demoUrl', $tenant->url));
    }

    public function test_an_inactive_sales_agenda_hides_the_section(): void
    {
        config(['app.sales_slug' => 'apresentacao']);
        $this->makeTenant(['slug' => 'apresentacao', 'active' => false, 'is_demo' => true]);

        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('demoUrl', null));
    }

    public function test_it_never_shows_up_as_a_client_on_the_landing(): void
    {
        config(['app.sales_slug' => 'apresentacao']);
        $this->makeTenant(['slug' => 'apresentacao', 'active' => true, 'is_demo' => true]);

        $props = $this->get('/')->viewData('page')['props'];

        $this->assertNotContains('apresentacao', collect($props['tenants'])->pluck('slug')->all());
    }

    public function test_the_command_is_idempotent(): void
    {
        config(['app.sales_slug' => 'apresentacao']);

        $this->artisan('marcai:comercial')->assertSuccessful();
        $this->artisan('marcai:comercial')->assertSuccessful();

        $this->assertSame(1, Tenant::where('slug', 'apresentacao')->count());

        $tenant = Tenant::where('slug', 'apresentacao')->first();

        $this->assertTrue($tenant->is_demo, 'A agenda comercial nao pode entrar nas metricas.');
        $this->assertSame(1, $tenant->services()->count());
        $this->assertSame(0.0, (float) $tenant->services()->first()->price);
    }
}
