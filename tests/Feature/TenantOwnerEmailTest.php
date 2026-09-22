<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class TenantOwnerEmailTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'active' => true]);
    }

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Salao Teste',
            'slug' => 'salao-teste',
            'mode' => 1,
            'primary_color' => '#0D9488',
            'secondary_color' => '#18181B',
            'timezone' => 'America/Sao_Paulo',
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 30,
            'max_advance_days' => 60,
            'reminder_minutes_before' => 20,
            'active' => true,
        ], $overrides);
    }

    public function test_admin_changes_the_owner_email(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao-teste', 'name' => 'Salao Teste']);
        $owner = $this->makeOwner($tenant, ['email' => 'temporario@exemplo.local']);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload([
                'owner_email' => 'dono@salaoreal.com.br',
            ]))
            ->assertRedirect();

        $this->assertSame('dono@salaoreal.com.br', $owner->refresh()->email);
    }

    public function test_the_owner_can_log_in_with_the_new_email(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao-teste', 'name' => 'Salao Teste']);
        $this->makeOwner($tenant, ['email' => 'temporario@exemplo.local']);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload([
                'owner_email' => 'dono@salaoreal.com.br',
                'owner_password' => 'senha-bem-forte',
            ]))
            ->assertRedirect();

        $this->post($this->tenantUrl($tenant, '/login'), [
            'email' => 'dono@salaoreal.com.br',
            'password' => 'senha-bem-forte',
        ])->assertRedirect();

        $this->assertAuthenticated();
    }

    public function test_an_email_already_in_use_is_refused_with_a_message(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao-teste', 'name' => 'Salao Teste']);
        $this->makeOwner($tenant, ['email' => 'temporario@exemplo.local']);

        User::factory()->create(['email' => 'ocupado@exemplo.com.br']);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload([
                'owner_email' => 'ocupado@exemplo.com.br',
            ]))
            ->assertSessionHasErrors('owner_email');
    }

    public function test_keeping_the_same_email_is_not_a_conflict(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao-teste', 'name' => 'Salao Teste']);
        $this->makeOwner($tenant, ['email' => 'temporario@exemplo.local']);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload([
                'owner_email' => 'temporario@exemplo.local',
            ]))
            ->assertSessionHasNoErrors();
    }

    public function test_the_edit_screen_shows_the_current_owner_email(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao-teste', 'name' => 'Salao Teste']);
        $this->makeOwner($tenant, ['email' => 'temporario@exemplo.local']);

        $this->actingAs($this->admin())
            ->get("http://localhost/admin/tenants/{$tenant->id}/edit")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('owner.email', 'temporario@exemplo.local'));
    }
}
