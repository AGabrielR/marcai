<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class DeletedRecordUniquenessTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function deletedUser(array $attributes): User
    {
        $user = User::factory()->create($attributes);
        $user->delete();

        return $user;
    }

    protected function tenantPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Salao Novo',
            'slug' => 'salao-novo',
            'mode' => 1,
            'primary_color' => '#0D9488',
            'secondary_color' => '#18181B',
            'timezone' => 'America/Sao_Paulo',
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 30,
            'max_advance_days' => 60,
            'reminder_minutes_before' => 20,
            'active' => true,
            'owner_name' => 'Dona do Salao',
            'owner_email' => 'dona@salaonovo.com.br',
            'owner_password' => 'senha-bem-forte',
        ], $overrides);
    }

    public function test_new_client_with_the_email_of_a_deleted_user_gets_a_message_instead_of_500(): void
    {
        $this->deletedUser(['email' => 'dona@salaonovo.com.br']);

        $this->actingAs($this->admin())
            ->post('http://localhost/admin/tenants', $this->tenantPayload())
            ->assertSessionHasErrors(['owner_email' => 'Este e-mail já está em uso.']);

        $this->assertNull(Tenant::where('slug', 'salao-novo')->first());
    }

    public function test_new_client_with_the_phone_of_a_deleted_user_gets_a_message_instead_of_500(): void
    {
        $this->deletedUser(['phone' => '67999990001']);

        $this->actingAs($this->admin())
            ->post('http://localhost/admin/tenants', $this->tenantPayload([
                'owner_email' => null,
                'owner_phone' => '(67) 99999-0001',
            ]))
            ->assertSessionHasErrors(['owner_phone' => 'Este telefone já está em uso por outro acesso.']);
    }

    public function test_editing_the_owner_to_the_email_of_a_deleted_user_gets_a_message(): void
    {
        $tenant = $this->makeTenant(['slug' => 'salao-novo', 'name' => 'Salao Novo']);
        $this->makeOwner($tenant, ['email' => 'temporario@exemplo.local']);
        $this->deletedUser(['email' => 'apagado@exemplo.com.br']);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->tenantPayload([
                'owner_email' => 'apagado@exemplo.com.br',
                'owner_password' => null,
            ]))
            ->assertSessionHasErrors('owner_email');
    }

    public function test_the_subdomain_of_a_deleted_client_gets_a_message_instead_of_500(): void
    {
        $this->makeTenant(['slug' => 'salao-novo'])->delete();

        $this->actingAs($this->admin())
            ->post('http://localhost/admin/tenants', $this->tenantPayload())
            ->assertSessionHasErrors([
                'slug' => 'Este subdomínio já está em uso ou pertence a um cliente removido há menos de 90 dias.',
            ]);
    }

    public function test_seller_with_the_phone_of_a_deleted_user_gets_a_message_instead_of_500(): void
    {
        $this->deletedUser(['phone' => '67999990001']);

        $this->actingAs($this->admin())
            ->post('http://localhost/admin/financeiro/parceiros', [
                'name' => 'Parceria Sul',
                'active' => true,
                'seller_name' => 'Joana Vendas',
                'seller_phone' => '(67) 99999-0001',
                'seller_password' => 'senha-forte-1',
            ])
            ->assertSessionHasErrors(['seller_phone' => 'Já existe um acesso com este telefone.']);
    }

    public function test_staff_with_the_email_of_a_deleted_user_gets_a_message_instead_of_500(): void
    {
        $tenant = $this->makeTenant();
        $this->deletedUser(['email' => 'apagado@exemplo.com.br']);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Fulano',
                'email' => 'apagado@exemplo.com.br',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors('email');
    }
}
