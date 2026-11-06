<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class GuideTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function seller(): User
    {
        $partner = Partner::create(['name' => 'Parceira', 'slug' => 'parceira']);

        return User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => $partner->id, 'active' => true, 'email' => 'camila@agenda.local', 'phone' => null]);
    }

    public function test_the_public_guide_opens_for_each_kind_of_business_and_google_can_read_it(): void
    {
        $this->get('http://localhost/guia/servicos')
            ->assertOk()
            ->assertSee('index, follow', false)
            ->assertSee('<link rel="canonical" href="http://localhost/guia/servicos"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Central/Guide')
                ->where('mode', 'servicos'));

        $this->get('http://localhost/guia/pedidos')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'pedidos'));
    }

    public function test_the_guide_address_without_a_kind_opens_the_scheduling_guide(): void
    {
        $this->get('http://localhost/guia')->assertRedirect('/guia/servicos');
    }

    public function test_an_unknown_kind_and_a_business_address_do_not_open_the_guide(): void
    {
        $this->get('http://localhost/guia/outro')->assertNotFound();

        $tenant = $this->makeTenant();
        $this->get($this->tenantUrl($tenant, '/guia/servicos'))->assertNotFound();
    }

    public function test_the_sitemap_lists_both_guides(): void
    {
        $this->get('http://localhost/sitemap.xml')
            ->assertOk()
            ->assertSee('<loc>http://localhost/guia/servicos</loc>', false)
            ->assertSee('<loc>http://localhost/guia/pedidos</loc>', false);
    }

    public function test_links_already_sent_to_the_old_brochures_open_the_guide(): void
    {
        $this->get('http://localhost/materiais/conheca-agendamentos')->assertStatus(301)->assertRedirect('/guia/servicos');
        $this->get('http://localhost/materiais/conheca-pedidos')->assertStatus(301)->assertRedirect('/guia/pedidos');
    }

    public function test_the_seller_guide_is_only_for_the_sales_team(): void
    {
        $this->actingAs($this->seller())->get('http://localhost/admin/guia-do-vendedor')
            ->assertOk()
            ->assertSee('noindex', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/SellerGuide'));

        auth()->logout();
        $this->get('http://localhost/admin/guia-do-vendedor')->assertRedirect();
    }

    public function test_the_guide_opens_inside_the_panel_for_owner_and_staff(): void
    {
        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();

        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, '/painel/ajuda'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Panel/Help'));
        $this->actingAs($staff)->get($this->tenantUrl($tenant, '/painel/ajuda'))->assertOk();
        app(\App\Support\TenantContext::class)->set(null);
        $this->get('http://localhost/painel/ajuda')->assertNotFound();
    }
}
