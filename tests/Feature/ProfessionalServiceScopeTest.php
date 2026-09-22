<?php

namespace Tests\Feature;

use App\Models\Professional;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ProfessionalServiceScopeTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_professional_without_services_offers_every_service(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure']);
        $professional = Professional::factory()->create(['tenant_id' => $tenant->id]);

        $offered = Service::query()->forProfessional($professional->id)->pluck('id');

        $this->assertTrue($offered->contains($corte->id));
        $this->assertTrue($offered->contains($manicure->id));
    }

    public function test_professional_with_services_offers_only_those(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure']);
        $maria = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Maria']);
        $maria->services()->sync([$manicure->id]);

        $offered = Service::query()->forProfessional($maria->id)->pluck('id');

        $this->assertTrue($offered->contains($manicure->id));
        $this->assertFalse($offered->contains($corte->id));
    }

    public function test_service_lists_specialists_plus_generalists(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure']);

        $maria = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Maria']);
        $maria->services()->sync([$manicure->id]);

        $joao = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Joao']);
        $joao->services()->sync([$corte->id]);

        $curinga = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Curinga']);

        $forCorte = Professional::query()->forService($corte->id)->pluck('name');

        $this->assertTrue($forCorte->contains('Joao'));
        $this->assertTrue($forCorte->contains('Curinga'));
        $this->assertFalse($forCorte->contains('Maria'));
    }

    public function test_panel_saves_and_reloads_the_services_of_a_professional(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $owner = $this->makeOwner($tenant);
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure']);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Maria',
                'color' => '#0D9488',
                'active' => true,
                'service_ids' => [$manicure->id],
            ])
            ->assertRedirect();

        $maria = Professional::where('name', 'Maria')->firstOrFail();

        $this->assertEquals([$manicure->id], $maria->services->pluck('id')->all());

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, "/painel/profissionais/{$maria->id}/editar"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('professional.service_ids', [$manicure->id])
                ->has('services', 2));

        $this->assertNotContains($corte->id, $maria->services->pluck('id')->all());
    }

    public function test_professional_cannot_be_linked_to_a_service_from_another_tenant(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $owner = $this->makeOwner($tenant);
        $other = $this->makeTenant(['slug' => 'outro', 'professionals_enabled' => true]);
        $alheio = $this->makeService($other, 1, ['name' => 'Servico alheio']);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Maria',
                'color' => '#0D9488',
                'active' => true,
                'service_ids' => [$alheio->id],
            ])
            ->assertSessionHasErrors('service_ids.0');
    }

    public function test_public_payload_carries_the_services_of_each_professional(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure']);

        $maria = Professional::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Maria',
            'sort_order' => 0,
        ]);
        $maria->services()->sync([$manicure->id]);

        Professional::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Curinga',
            'sort_order' => 1,
        ]);

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('professionals', 2)
                ->where('professionals.0.service_ids', [$manicure->id])
                ->where('professionals.1.service_ids', []));

        $this->assertNotNull($corte);
    }

    public function test_updating_without_the_key_keeps_the_existing_services(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $owner = $this->makeOwner($tenant);
        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure']);
        $maria = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Maria']);
        $maria->services()->sync([$manicure->id]);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, "/painel/profissionais/{$maria->id}"), [
                'name' => 'Maria Silva',
                'color' => '#0D9488',
                'active' => true,
            ])
            ->assertRedirect();

        $this->assertEquals([$manicure->id], $maria->refresh()->services->pluck('id')->all());
    }
}
