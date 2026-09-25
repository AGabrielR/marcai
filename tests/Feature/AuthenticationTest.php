<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class AuthenticationTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_on_central_domain(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@agenda.local']);

        $this->post('http://localhost/login', [
            'login' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_tenant_user_cannot_login_on_central_domain(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->from('http://localhost/login')
            ->post('http://localhost/login', [
                'login' => $owner->email,
                'password' => 'password',
            ])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_tenant_user_can_login_on_its_own_subdomain(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->post($this->tenantUrl($tenant, '/login'), [
            'login' => $owner->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($owner);
    }

    public function test_user_cannot_login_on_another_tenant_subdomain(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $owner = $this->makeOwner($other);

        $this->from($this->tenantUrl($tenant, '/login'))
            ->post($this->tenantUrl($tenant, '/login'), [
                'login' => $owner->email,
                'password' => 'password',
            ])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $owner->update(['active' => false]);

        $this->from($this->tenantUrl($tenant, '/login'))
            ->post($this->tenantUrl($tenant, '/login'), [
                'login' => $owner->email,
                'password' => 'password',
            ])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }
}
