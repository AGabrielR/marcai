<?php
namespace Tests\Feature;
use App\Enums\UserRole;
use App\Models\{Partner, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class SellerAccountLinkTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_the_account_link_in_the_seller_menu_is_not_a_dead_end(): void
    {
        $partner = Partner::create(['name' => 'Parceria', 'slug' => 'parceria-'.uniqid(), 'active' => true]);
        $seller = User::factory()->create([
            'role' => UserRole::Vendedor, 'partner_id' => $partner->id,
            'tenant_id' => null, 'active' => true,
        ]);

        $this->actingAs($seller)->get('/admin/minha-conta')->assertOk();
    }

    public function test_the_seller_can_change_their_own_password(): void
    {
        $partner = Partner::create(['name' => 'Parceria', 'slug' => 'parceria-'.uniqid(), 'active' => true]);
        $seller = User::factory()->create([
            'role' => UserRole::Vendedor, 'partner_id' => $partner->id,
            'tenant_id' => null, 'active' => true, 'password' => 'senha-antiga-1',
        ]);

        $this->actingAs($seller)->put('/admin/minha-conta/senha', [
            'current_password' => 'senha-antiga-1',
            'password' => 'senha-nova-9',
            'password_confirmation' => 'senha-nova-9',
        ])->assertSessionHasNoErrors();
    }

    public function test_the_client_list_sends_no_null_metrics(): void
    {
        $partner = Partner::create(['name' => 'Parceria', 'slug' => 'parceria-'.uniqid(), 'active' => true]);
        $seller = User::factory()->create([
            'role' => UserRole::Vendedor, 'partner_id' => $partner->id,
            'tenant_id' => null, 'active' => true,
        ]);

        $props = $this->actingAs($seller)->get('/admin/tenants')->viewData('page')['props'];

        $this->assertTrue($props['isSeller']);
        $this->assertNull($props['metrics'], 'Vendedor nao ve as metricas da plataforma.');
    }

    public function test_the_financial_screen_stays_out_of_reach(): void
    {
        $partner = Partner::create(['name' => 'Parceria', 'slug' => 'parceria-'.uniqid(), 'active' => true]);
        $seller = User::factory()->create([
            'role' => UserRole::Vendedor, 'partner_id' => $partner->id,
            'tenant_id' => null, 'active' => true,
        ]);

        $this->actingAs($seller)->get('/admin/financeiro')->assertForbidden();
        $this->actingAs($seller)->get('/admin/relatorios')->assertForbidden();
        $this->actingAs($seller)->get('/admin/dashboard')->assertForbidden();
    }
}
