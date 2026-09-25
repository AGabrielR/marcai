<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class SellerLoginCreationTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Parceria Sul',
            'active' => true,
            'seller_name' => 'Joana Vendas',
            'seller_phone' => '(67) 99999-0001',
            'seller_password' => 'senha-forte-1',
        ], $override);
    }

    public function test_creating_a_partner_creates_the_seller_login(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/financeiro/parceiros', $this->payload())
            ->assertRedirect();

        $seller = Partner::first()->seller;

        $this->assertNotNull($seller);
        $this->assertSame(UserRole::Vendedor, $seller->role);
        $this->assertSame('67999990001', $seller->phone);
        $this->assertNull($seller->tenant_id);
    }

    public function test_the_seller_can_actually_log_in(): void
    {
        $this->actingAs($this->admin())->post('/admin/financeiro/parceiros', $this->payload());
        $this->post('/logout');

        $this->post('/login', [
            'login' => '(67) 99999-0001',
            'password' => 'senha-forte-1',
        ])->assertRedirect(route('admin.sales'));

        $this->assertTrue(auth()->user()->isSeller());
    }

    public function test_a_partner_without_seller_fields_creates_no_user(): void
    {
        $this->actingAs($this->admin())->post('/admin/financeiro/parceiros', [
            'name' => 'Só parceiro',
            'active' => true,
        ])->assertRedirect();

        $this->assertNull(Partner::first()->seller);
        $this->assertSame(0, User::where('role', UserRole::Vendedor->value)->count());
    }

    public function test_it_demands_phone_or_email(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/financeiro/parceiros', $this->payload(['seller_phone' => null]))
            ->assertSessionHasErrors('seller_phone');
    }

    public function test_it_demands_a_password_on_the_first_access(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/financeiro/parceiros', $this->payload(['seller_password' => null]))
            ->assertSessionHasErrors('seller_password');
    }

    public function test_updating_without_a_password_keeps_the_current_one(): void
    {
        $this->actingAs($this->admin())->post('/admin/financeiro/parceiros', $this->payload());
        $partner = Partner::first();
        $hash = $partner->seller->password;

        $this->actingAs($this->admin())->put("/admin/financeiro/parceiros/{$partner->id}", [
            'name' => 'Parceria Sul',
            'active' => true,
            'seller_name' => 'Joana Vendas Silva',
            'seller_phone' => '(67) 99999-0001',
        ])->assertRedirect();

        $seller = $partner->fresh()->seller;

        $this->assertSame('Joana Vendas Silva', $seller->name);
        $this->assertSame($hash, $seller->password);
    }

    public function test_the_seller_phone_cannot_collide_with_another_account(): void
    {
        User::factory()->create(['phone' => '67999990001', 'tenant_id' => null, 'role' => UserRole::Admin]);

        $this->actingAs($this->admin())
            ->post('/admin/financeiro/parceiros', $this->payload())
            ->assertSessionHasErrors('seller_phone');
    }
}
