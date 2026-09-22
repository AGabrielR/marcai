<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Location;
use App\Models\Professional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ProfessionalTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_each_professional_keeps_its_own_agenda(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $service = $this->makeService($tenant);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos']);
        $rodrigo = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rodrigo']);
        $date = $this->nextWeekday();

        $payload = [
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ];

        $this->post($this->tenantUrl($tenant, '/agendar'), $payload + ['professional_id' => $marcos->id])
            ->assertRedirect();

        $marcosSlots = collect($this->getJson($this->tenantUrl(
            $tenant,
            "/disponibilidade?service={$service->id}&date={$date}&professional={$marcos->id}"
        ))->json('slots'))->keyBy('time');

        $rodrigoSlots = collect($this->getJson($this->tenantUrl(
            $tenant,
            "/disponibilidade?service={$service->id}&date={$date}&professional={$rodrigo->id}"
        ))->json('slots'))->keyBy('time');

        $this->assertFalse($marcosSlots['10:00']['available']);
        $this->assertTrue($rodrigoSlots['10:00']['available']);

        $this->post($this->tenantUrl($tenant, '/agendar'), $payload + ['professional_id' => $rodrigo->id])
            ->assertRedirect();

        $this->assertSame(2, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_same_professional_cannot_be_double_booked(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $service = $this->makeService($tenant);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id]);

        $payload = [
            'service_id' => $service->id,
            'professional_id' => $marcos->id,
            'scheduled_date' => $this->nextWeekday(),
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

    public function test_professionals_are_ignored_while_the_toggle_is_off(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => false]);
        $service = $this->makeService($tenant);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id]);

        $this->get($this->tenantUrl($tenant))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('professionalsEnabled', false)
                ->has('professionals', 0));

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'professional_id' => $marcos->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();

        $this->assertNull(Appointment::withoutGlobalScope('tenant')->first()->professional_id);
    }

    public function test_inactive_professional_is_not_offered(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $this->makeService($tenant);
        Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ativo']);
        Professional::factory()->inactive()->create(['tenant_id' => $tenant->id, 'name' => 'Inativo']);

        $this->get($this->tenantUrl($tenant))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('professionals', 1)
                ->where('professionals.0.name', 'Ativo'));
    }

    public function test_professionals_are_filtered_by_unit(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'professionals_enabled' => true]);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id]);
        $pinheiros = Location::factory()->create(['tenant_id' => $tenant->id]);

        Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Do Centro'])
            ->locations()->sync([$centro->id]);
        Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'De Pinheiros'])
            ->locations()->sync([$pinheiros->id]);
        Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Volante']);

        $team = app(\App\Services\ProfessionalService::class);
        app(\App\Support\TenantContext::class)->set($tenant);

        $names = $team->getActive($centro->id)->pluck('name')->all();

        $this->assertContains('Do Centro', $names);
        $this->assertContains('Volante', $names);
        $this->assertNotContains('De Pinheiros', $names);
    }

    public function test_professional_can_serve_more_than_one_unit(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'professionals_enabled' => true]);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id]);
        $pinheiros = Location::factory()->create(['tenant_id' => $tenant->id]);
        $moema = Location::factory()->create(['tenant_id' => $tenant->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Wesley Souza',
                'role' => 'Barbeiro',
                'color' => '#0D9488',
                'active' => true,
                'location_ids' => [$centro->id, $pinheiros->id],
            ])
            ->assertRedirect();

        $professional = Professional::where('tenant_id', $tenant->id)->firstOrFail();

        $this->assertEqualsCanonicalizing(
            [$centro->id, $pinheiros->id],
            $professional->locations->pluck('id')->all()
        );

        app(\App\Support\TenantContext::class)->set($tenant);
        $team = app(\App\Services\ProfessionalService::class);

        $this->assertContains('Wesley Souza', $team->getActive($centro->id)->pluck('name')->all());
        $this->assertContains('Wesley Souza', $team->getActive($pinheiros->id)->pluck('name')->all());
        $this->assertNotContains('Wesley Souza', $team->getActive($moema->id)->pluck('name')->all());
    }

    public function test_professional_without_units_serves_every_unit(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'professionals_enabled' => true]);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id]);
        $pinheiros = Location::factory()->create(['tenant_id' => $tenant->id]);

        Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Volante']);

        app(\App\Support\TenantContext::class)->set($tenant);
        $team = app(\App\Services\ProfessionalService::class);

        $this->assertContains('Volante', $team->getActive($centro->id)->pluck('name')->all());
        $this->assertContains('Volante', $team->getActive($pinheiros->id)->pluck('name')->all());
    }

    public function test_units_from_another_tenant_are_rejected(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'professionals_enabled' => true]);
        $other = $this->makeTenant(['slug' => 'manicure', 'locations_enabled' => true]);
        $alheia = Location::factory()->create(['tenant_id' => $other->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Wesley Souza',
                'color' => '#0D9488',
                'active' => true,
                'location_ids' => [$alheia->id],
            ])
            ->assertSessionHasErrors('location_ids.0');
    }

    public function test_owner_sees_only_its_own_professionals(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Minha equipe']);
        Professional::factory()->create(['tenant_id' => $other->id, 'name' => 'Equipe alheia']);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/profissionais'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Professionals/Index')
                ->has('professionals', 1)
                ->where('professionals.0.name', 'Minha equipe'));
    }

    public function test_owner_cannot_edit_professional_from_another_tenant(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $foreign = Professional::factory()->create(['tenant_id' => $other->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, "/painel/profissionais/{$foreign->id}/editar"))
            ->assertNotFound();
    }

    public function test_panel_agenda_is_filtered_by_professional(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $service = $this->makeService($tenant);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos']);
        $rodrigo = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rodrigo']);
        $date = $this->nextWeekday();

        foreach ([$marcos, $rodrigo] as $person) {
            $this->post($this->tenantUrl($tenant, '/agendar'), [
                'service_id' => $service->id,
                'professional_id' => $person->id,
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'customer_name' => 'Cliente de '.$person->name,
                'customer_phone' => '(11) 99999-0000',
            ])->assertRedirect();
        }

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, "/painel/dashboard?date={$date}&professional={$rodrigo->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedProfessional', $rodrigo->id)
                ->where('agenda.total', 1));
    }
}
