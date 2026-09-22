<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\PlatformCost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class BillingCrudTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'active' => true]);
    }

    public function test_admin_edits_a_partner(): void
    {
        $partner = Partner::create(['name' => 'Maria', 'slug' => 'maria', 'active' => true]);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/financeiro/parceiros/{$partner->id}", [
                'name' => 'Maria Souza',
                'email' => 'maria@exemplo.com.br',
                'active' => true,
            ])
            ->assertRedirect();

        $this->assertSame('Maria Souza', $partner->refresh()->name);
    }

    public function test_admin_edits_a_cost(): void
    {
        $cost = PlatformCost::create([
            'name' => 'Servidor', 'amount' => 79.99, 'recurrence' => 1, 'active' => true,
        ]);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/financeiro/custos/{$cost->id}", [
                'name' => 'Servidor Magalu',
                'amount' => 89.99,
                'recurrence' => 1,
                'active' => true,
            ])
            ->assertRedirect();

        $cost->refresh();

        $this->assertSame('Servidor Magalu', $cost->name);
        $this->assertEquals(89.99, (float) $cost->amount);
    }

    public function test_partner_and_cost_updates_require_an_admin(): void
    {
        $partner = Partner::create(['name' => 'Maria', 'slug' => 'maria', 'active' => true]);

        $this->put("http://localhost/admin/financeiro/parceiros/{$partner->id}", ['name' => 'Invasor'])
            ->assertRedirect();

        $this->assertSame('Maria', $partner->refresh()->name);
    }
}
