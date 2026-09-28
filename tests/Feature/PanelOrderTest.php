<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\TenantMode;
use App\Events\AppointmentCreated;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PanelOrderTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function shop(array $attributes = []): array
    {
        $tenant = $this->makeTenant(array_merge([
            'mode' => TenantMode::Produtos,
            'orders_per_window' => 6,
            'delivery_enabled' => true,
            'delivery_fee' => 12,
        ], $attributes));

        $belga = $this->makeService($tenant, 1, ['name' => 'Cookie Belga', 'price' => 12]);
        $pistache = $this->makeService($tenant, 1, ['name' => 'Cookie Pistache', 'price' => 16]);

        return [$tenant, $belga, $pistache];
    }

    protected function payload(array $items, array $overrides = []): array
    {
        return array_merge([
            'items' => $items,
            'fulfillment' => FulfillmentType::Entrega->value,
            'delivery_address' => 'Rua das Acácias, 120',
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(11) 98765-4321',
            'notes' => 'Caixa de presente',
        ], $overrides);
    }

    public function test_the_owner_writes_down_an_order_with_items_and_delivery(): void
    {
        Event::fake([AppointmentCreated::class]);
        [$tenant, $belga, $pistache] = $this->shop();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/pedidos'), $this->payload([
                ['service_id' => $belga->id, 'quantity' => 4],
                ['service_id' => $pistache->id, 'quantity' => 2],
            ]))
            ->assertRedirect($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertSessionHasNoErrors();

        $order = Appointment::withoutGlobalScope('tenant')->with('items')->firstOrFail();

        $this->assertSame(AppointmentStatus::Confirmado, $order->status);
        $this->assertSame(FulfillmentType::Entrega, $order->fulfillment);
        $this->assertSame('Rua das Acácias, 120', $order->delivery_address);
        $this->assertEquals(92.0, (float) $order->price);
        $this->assertEquals([4, 2], $order->items->sortBy('name')->pluck('quantity')->values()->all());
        $this->assertNotNull($order->customer_id);
        $this->assertSame('11987654321', Customer::withoutGlobalScopes()->find($order->customer_id)->phone);

        Event::assertNotDispatched(AppointmentCreated::class);
    }

    public function test_the_reception_can_write_down_an_order_too(): void
    {
        [$tenant, $belga] = $this->shop();
        $reception = User::factory()->staffOf($tenant)->create();

        $this->actingAs($reception)
            ->post($this->tenantUrl($tenant, '/painel/pedidos'), $this->payload(
                [['service_id' => $belga->id, 'quantity' => 1]],
                ['fulfillment' => FulfillmentType::Retirada->value, 'delivery_address' => null]
            ))
            ->assertSessionHasNoErrors();

        $order = Appointment::withoutGlobalScope('tenant')->firstOrFail();

        $this->assertSame(FulfillmentType::Retirada, $order->fulfillment);
        $this->assertEquals(12.0, (float) $order->price);
    }

    public function test_a_full_window_is_refused(): void
    {
        [$tenant, $belga] = $this->shop(['orders_per_window' => 1]);
        $owner = $this->makeOwner($tenant);
        $payload = $this->payload([['service_id' => $belga->id, 'quantity' => 1]]);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/pedidos'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/pedidos'), $payload)->assertSessionHasErrors('start_time');

        $this->assertSame(1, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_a_product_from_another_business_never_enters_the_order(): void
    {
        [$tenant, $belga] = $this->shop();
        $other = $this->makeTenant(['slug' => 'outra', 'mode' => TenantMode::Produtos]);
        $foreign = $this->makeService($other, 1, ['name' => 'Bolo alheio', 'price' => 99]);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/pedidos'), $this->payload([
                ['service_id' => $belga->id, 'quantity' => 1],
                ['service_id' => $foreign->id, 'quantity' => 3],
            ]))
            ->assertSessionHasNoErrors();

        $order = Appointment::withoutGlobalScope('tenant')->with('items')->firstOrFail();

        $this->assertSame(['Cookie Belga'], $order->items->pluck('name')->all());
    }

    public function test_the_form_carries_the_catalog_and_the_delivery_rules(): void
    {
        [$tenant] = $this->shop();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/pedidos/novo'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Orders/Create')
                ->has('products', 2)
                ->where('delivery.enabled', true)
                ->where('delivery.fee', 12)
            );
    }

    public function test_the_service_form_sends_a_shop_to_the_order_form(): void
    {
        [$tenant] = $this->shop();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/agendamentos/novo'))
            ->assertRedirect($this->tenantUrl($tenant, '/painel/pedidos/novo'));
    }

    public function test_a_shop_cannot_create_an_order_without_items_through_the_service_route(): void
    {
        [$tenant, $belga] = $this->shop();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $belga->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Sem itens',
                'customer_phone' => '(11) 98765-4321',
                'frequency' => 1,
                'occurrences' => 1,
            ])
            ->assertNotFound();
    }

    public function test_a_service_business_has_no_order_form(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/pedidos/novo'))->assertNotFound();
        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/pedidos'), [])->assertNotFound();
    }
}
