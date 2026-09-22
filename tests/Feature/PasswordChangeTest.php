<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PasswordChangeTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_owner_changes_the_password(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/configuracoes/senha'), [
                'current_password' => 'password',
                'password' => 'senha-nova-forte-2026',
                'password_confirmation' => 'senha-nova-forte-2026',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('senha-nova-forte-2026', $owner->refresh()->password));
    }

    public function test_wrong_current_password_is_refused(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/configuracoes/senha'), [
                'current_password' => 'nao-e-a-minha-senha',
                'password' => 'senha-nova-forte-2026',
                'password_confirmation' => 'senha-nova-forte-2026',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $owner->refresh()->password));
    }

    public function test_confirmation_must_match(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/configuracoes/senha'), [
                'current_password' => 'password',
                'password' => 'senha-nova-forte-2026',
                'password_confirmation' => 'outra-coisa',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $owner->refresh()->password));
    }

    public function test_short_password_is_refused(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/configuracoes/senha'), [
                'current_password' => 'password',
                'password' => 'curta',
                'password_confirmation' => 'curta',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_guest_cannot_change_a_password(): void
    {
        $tenant = $this->makeTenant();

        $this->put($this->tenantUrl($tenant, '/painel/configuracoes/senha'), [
            'current_password' => 'password',
            'password' => 'senha-nova-forte-2026',
            'password_confirmation' => 'senha-nova-forte-2026',
        ])->assertRedirect('/login');
    }

    public function test_admin_has_its_own_screen(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('http://localhost/admin/minha-conta')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/Account'));

        $this->actingAs($admin)
            ->put('http://localhost/admin/minha-conta/senha', [
                'current_password' => 'password',
                'password' => 'senha-do-admin-2026',
                'password_confirmation' => 'senha-do-admin-2026',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('senha-do-admin-2026', $admin->refresh()->password));
    }

    public function test_owner_cannot_reach_the_admin_screen(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->get('http://localhost/admin/minha-conta')
            ->assertForbidden();
    }
}
