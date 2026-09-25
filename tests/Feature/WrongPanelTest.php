<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class WrongPanelTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_admin_on_a_client_panel_gets_a_way_out(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao', 'name' => 'Salão Teste']);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'active' => true, 'name' => 'Antonio']);

        $this->actingAs($admin)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Errors/WrongPanel')
                ->where('tenant.name', 'Salão Teste')
                ->where('user.name', 'Antonio')
                ->where('user.role', 'Administrador')
                ->has('centralUrl'));
    }

    public function test_seller_on_a_client_panel_gets_the_same_way_out(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao', 'name' => 'Salão Teste']);
        $partner = Partner::create(['name' => 'Maria', 'active' => true]);
        $seller = User::factory()->create([
            'role' => UserRole::Vendedor,
            'partner_id' => $partner->id,
            'active' => true,
        ]);

        $this->actingAs($seller)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Errors/WrongPanel'));
    }

    public function test_an_owner_from_another_tenant_still_gets_a_plain_403(): void
    {
        $mine = $this->makeTenant(['slug' => 'meu', 'name' => 'Meu']);
        $other = $this->makeTenant(['slug' => 'outro', 'name' => 'Outro']);
        $owner = $this->makeOwner($other);

        $this->actingAs($owner)
            ->get($this->tenantUrl($mine, '/painel/dashboard'))
            ->assertForbidden();
    }

    public function test_the_real_owner_still_gets_in(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao', 'name' => 'Salão Teste']);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertOk();
    }

    public function test_the_public_page_tells_the_layout_who_is_logged_in(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao', 'name' => 'Salão Teste']);
        $this->makeService($tenant);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'active' => true]);

        $this->actingAs($admin)
            ->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user.tenant_id', null)
                ->where('tenant.id', $tenant->id)
                ->has('centralUrl'));
    }
}
