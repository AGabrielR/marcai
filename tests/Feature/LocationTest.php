<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class LocationTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_booking_requires_a_location_when_the_tenant_has_one(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $service = $this->makeService($tenant);
        Location::factory()->create(['tenant_id' => $tenant->id]);

        $this->from($this->tenantUrl($tenant))
            ->post($this->tenantUrl($tenant, '/agendar'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Fulano da Silva',
                'customer_phone' => '(11) 99999-0000',
            ])
            ->assertSessionHasErrors('location_id');

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_booking_without_locations_stays_optional(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();

        $this->assertNull(Appointment::withoutGlobalScope('tenant')->first()->location_id);
    }

    public function test_booking_stores_the_chosen_location(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $service = $this->makeService($tenant);
        $location = Location::factory()->create(['tenant_id' => $tenant->id]);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'location_id' => $location->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();

        $this->assertSame($location->id, Appointment::withoutGlobalScope('tenant')->first()->location_id);
    }

    public function test_location_from_another_tenant_is_rejected(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $other = $this->makeTenant(['slug' => 'manicure']);
        $service = $this->makeService($tenant);
        Location::factory()->create(['tenant_id' => $tenant->id]);
        $foreign = Location::factory()->create(['tenant_id' => $other->id]);

        $this->from($this->tenantUrl($tenant))
            ->post($this->tenantUrl($tenant, '/agendar'), [
                'service_id' => $service->id,
                'location_id' => $foreign->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Fulano da Silva',
                'customer_phone' => '(11) 99999-0000',
            ])
            ->assertSessionHasErrors('location_id');

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_inactive_location_is_not_offered(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $this->makeService($tenant);
        Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Aberta']);
        Location::factory()->inactive()->create(['tenant_id' => $tenant->id, 'name' => 'Fechada']);

        $this->get($this->tenantUrl($tenant))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/Booking')
                ->has('locations', 1)
                ->where('locations.0.name', 'Aberta'));
    }

    public function test_locations_are_ignored_while_the_toggle_is_off(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => false]);
        $service = $this->makeService($tenant);
        Location::factory()->create(['tenant_id' => $tenant->id]);

        $this->get($this->tenantUrl($tenant))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('locationsEnabled', false)
                ->has('locations', 0));

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();

        $this->assertNull(Appointment::withoutGlobalScope('tenant')->first()->location_id);
    }

    public function test_each_unit_keeps_its_own_agenda(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $service = $this->makeService($tenant);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Centro']);
        $pinheiros = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Pinheiros']);
        $date = $this->nextWeekday();

        $payload = [
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ];

        $this->post($this->tenantUrl($tenant, '/agendar'), $payload + ['location_id' => $centro->id])
            ->assertRedirect();

        $centroSlots = collect($this->getJson($this->tenantUrl(
            $tenant,
            "/disponibilidade?service={$service->id}&date={$date}&location={$centro->id}"
        ))->json('slots'))->keyBy('time');

        $pinheirosSlots = collect($this->getJson($this->tenantUrl(
            $tenant,
            "/disponibilidade?service={$service->id}&date={$date}&location={$pinheiros->id}"
        ))->json('slots'))->keyBy('time');

        $this->assertFalse($centroSlots['10:00']['available']);
        $this->assertTrue($pinheirosSlots['10:00']['available']);

        $this->post($this->tenantUrl($tenant, '/agendar'), $payload + ['location_id' => $pinheiros->id])
            ->assertRedirect();

        $this->assertSame(2, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_same_unit_cannot_be_double_booked(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $service = $this->makeService($tenant);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id]);
        $date = $this->nextWeekday();

        $payload = [
            'service_id' => $service->id,
            'location_id' => $centro->id,
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ];

        $this->post($this->tenantUrl($tenant, '/agendar'), $payload)->assertRedirect();

        $this->from($this->tenantUrl($tenant))
            ->post($this->tenantUrl($tenant, '/agendar'), $payload)
            ->assertSessionHasErrors('start_time');

        $this->assertSame(1, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_panel_agenda_is_filtered_by_unit(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $service = $this->makeService($tenant);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Centro']);
        $pinheiros = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Pinheiros']);
        $date = $this->nextWeekday();

        foreach ([$centro, $pinheiros] as $place) {
            $this->post($this->tenantUrl($tenant, '/agendar'), [
                'service_id' => $service->id,
                'location_id' => $place->id,
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'customer_name' => 'Cliente '.$place->name,
                'customer_phone' => '(11) 99999-0000',
            ])->assertRedirect();
        }

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, "/painel/dashboard?date={$date}&location={$pinheiros->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Dashboard')
                ->where('selectedLocation', $pinheiros->id)
                ->where('agenda.total', 1));
    }

    public function test_owner_sees_only_its_own_locations(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Minha unidade']);
        Location::factory()->create(['tenant_id' => $other->id, 'name' => 'Unidade alheia']);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/locais'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Locations/Index')
                ->has('locations', 1)
                ->where('locations.0.name', 'Minha unidade'));
    }

    public function test_owner_cannot_edit_location_from_another_tenant(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $foreign = Location::factory()->create(['tenant_id' => $other->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, "/painel/locais/{$foreign->id}/editar"))
            ->assertNotFound();
    }

    public function test_owner_can_create_a_location(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/locais'), [
                'name' => 'Parque Ibirapuera',
                'address' => 'Portão 7',
                'reference' => 'Pista de corrida',
                'active' => true,
                'sort_order' => 0,
            ])
            ->assertRedirect(route('panel.locations.index'));

        $location = Location::withoutGlobalScope('tenant')->first();

        $this->assertSame('parque-ibirapuera', $location->slug);
        $this->assertSame($tenant->id, $location->tenant_id);
    }
}
