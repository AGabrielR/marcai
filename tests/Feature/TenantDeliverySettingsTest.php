<?php

namespace Tests\Feature;

use App\Enums\TenantMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class TenantDeliverySettingsTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 30,
            'max_advance_days' => 60,
            'reminder_minutes_before' => 20,
            'whatsapp_template' => 'Ola {cliente}',
            'timezone' => 'America/Sao_Paulo',
        ], $overrides);
    }

    public function test_owner_turns_delivery_on_and_sets_the_fee(): void
    {
        $tenant = $this->makeTenant(['mode' => TenantMode::Produtos, 'delivery_enabled' => false]);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/configuracoes'), $this->payload([
                'delivery_enabled' => true,
                'delivery_fee' => 12.5,
            ]))
            ->assertRedirect();

        $tenant->refresh();

        $this->assertTrue($tenant->delivery_enabled);
        $this->assertEquals(12.5, (float) $tenant->delivery_fee);
    }

    public function test_owner_switches_to_pickup_only(): void
    {
        $tenant = $this->makeTenant([
            'mode' => TenantMode::Produtos,
            'delivery_enabled' => true,
            'delivery_fee' => 9.9,
        ]);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/configuracoes'), $this->payload([
                'delivery_enabled' => false,
            ]))
            ->assertRedirect();

        $this->assertFalse($tenant->refresh()->delivery_enabled);
    }

    public function test_a_broken_fee_is_refused(): void
    {
        $tenant = $this->makeTenant(['mode' => TenantMode::Produtos]);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/configuracoes'), $this->payload([
                'delivery_enabled' => true,
                'delivery_fee' => -5,
            ]))
            ->assertSessionHasErrors('delivery_fee');
    }

    public function test_the_settings_screen_carries_the_delivery_fields(): void
    {
        $tenant = $this->makeTenant([
            'mode' => TenantMode::Produtos,
            'delivery_enabled' => true,
            'delivery_fee' => 7.5,
        ]);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/configuracoes'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('settings.delivery_enabled', true)
                ->where('settings.delivery_fee', 7.5)
                ->where('settings.sells_products', true));
    }

    public function test_the_public_order_screen_follows_the_owner_choice(): void
    {
        $tenant = $this->makeTenant(['mode' => TenantMode::Produtos, 'delivery_enabled' => false]);
        $this->makeService($tenant);

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('deliveryFee', null)
                ->has('fulfillments', 1));
    }
}
