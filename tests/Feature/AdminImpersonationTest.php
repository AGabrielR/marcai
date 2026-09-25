<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TenantTestCase;

class AdminImpersonationTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Tenant $client;

    protected User $owner;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = $this->makeTenant(['slug' => 'barbearia']);
        $this->owner = $this->makeOwner($this->client, ['role' => UserRole::Cliente, 'active' => true]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function link(?Tenant $tenant = null, ?User $admin = null, int $seconds = 60): string
    {
        return URL::temporarySignedRoute(
            'panel.impersonate',
            now()->addSeconds($seconds),
            ['tenant' => ($tenant ?? $this->client)->id, 'admin' => ($admin ?? $this->admin)->id],
            absolute: false,
        );
    }

    public function test_the_admin_gets_a_link_to_the_client_host(): void
    {
        $response = $this->actingAs($this->admin)
            ->post("/admin/clientes/{$this->client->id}/entrar")
            ->assertOk();

        $url = $response->json('url');

        $this->assertStringStartsWith($this->client->url, $url);
        $this->assertStringContainsString('signature=', $url);
    }

    public function test_the_admin_lands_inside_the_client_panel(): void
    {
        $this->get($this->tenantUrl($this->client, $this->link()))
            ->assertRedirect(route('panel.dashboard'));

        $this->assertTrue(auth()->check());
        $this->assertSame($this->owner->id, auth()->id());
        $this->assertSame($this->admin->id, session('impersonator')['id']);
    }

    public function test_the_panel_says_out_loud_that_it_is_the_admin(): void
    {
        $this->get($this->tenantUrl($this->client, $this->link()));

        $props = $this->get($this->tenantUrl($this->client, '/painel/dashboard'))->viewData('page')['props'];

        $this->assertSame($this->admin->id, $props['impersonating']['id']);
    }

    public function test_a_seller_cannot_ask_to_enter(): void
    {
        $partner = Partner::create(['name' => 'Parceria', 'active' => true]);
        $seller = User::factory()->create([
            'role' => UserRole::Vendedor, 'partner_id' => $partner->id,
            'tenant_id' => null, 'active' => true,
        ]);

        $this->actingAs($seller)
            ->post("/admin/clientes/{$this->client->id}/entrar")
            ->assertForbidden();
    }

    public function test_an_owner_cannot_ask_to_enter(): void
    {
        $this->actingAs($this->owner)
            ->post("/admin/clientes/{$this->client->id}/entrar")
            ->assertForbidden();
    }

    public function test_a_tampered_link_is_refused(): void
    {
        $this->get($this->tenantUrl($this->client, $this->link()).'&admin=999')
            ->assertForbidden();
    }

    public function test_an_expired_link_is_refused(): void
    {
        $link = $this->link(seconds: 60);

        $this->travel(61)->seconds();

        $this->get($this->tenantUrl($this->client, $link))->assertForbidden();
        $this->assertFalse(auth()->check());
    }

    public function test_a_link_for_one_client_does_not_open_another(): void
    {
        $other = $this->makeTenant(['slug' => 'manicure']);
        $this->makeOwner($other, ['role' => UserRole::Cliente, 'active' => true]);

        $this->get($this->tenantUrl($other, $this->link()))->assertForbidden();
        $this->assertFalse(auth()->check());
    }

    public function test_a_link_naming_a_non_admin_is_refused(): void
    {
        $this->get($this->tenantUrl($this->client, $this->link(admin: $this->owner)))
            ->assertForbidden();
    }

    public function test_leaving_ends_the_session_on_that_host(): void
    {
        $this->get($this->tenantUrl($this->client, $this->link()));

        $this->post($this->tenantUrl($this->client, '/painel/sair-do-cliente'))
            ->assertOk()
            ->assertJson(['url' => rtrim(config('app.url'), '/').'/admin/tenants']);

        $this->assertFalse(auth()->check());
    }

    public function test_a_client_without_an_owner_gets_a_clear_message(): void
    {
        $orphan = $this->makeTenant(['slug' => 'sem-dono']);

        $this->actingAs($this->admin)
            ->post("/admin/clientes/{$orphan->id}/entrar")
            ->assertStatus(422)
            ->assertJsonStructure(['error']);
    }
}
