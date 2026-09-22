<?php

namespace Tests\Feature;

use App\Enums\FulfillmentType;
use App\Enums\TenantMode;
use App\Events\AppointmentCreated;
use App\Models\Appointment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class OrderTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function productTenant(array $attributes = [])
    {
        return $this->makeTenant(array_merge([
            'mode' => TenantMode::Produtos,
            'delivery_enabled' => true,
            'delivery_fee' => 10,
            'orders_per_window' => 6,
        ], $attributes));
    }

    public function test_product_tenant_renders_the_order_page(): void
    {
        $tenant = $this->productTenant();
        $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);

        $this->get($this->tenantUrl($tenant))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/Order')
                ->has('products', 1)
                ->where('deliveryFee', fn ($fee) => (float) $fee === 10.0));
    }

    public function test_new_order_shows_up_in_the_day_agenda(): void
    {
        $tenant = $this->productTenant();
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);
        $date = $this->nextWeekday();

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $cookie->id, 'quantity' => 2]],
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Retirada->value,
            'customer_name' => 'Juliana Prado',
            'customer_phone' => '(67) 99999-0001',
        ])->assertRedirect();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/dashboard?date='.$date))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Dashboard')
                ->where('agenda.is_orders', true)
                ->where('agenda.total', 1)
                ->where('agenda.rows', fn ($rows) => collect($rows)
                    ->firstWhere('time', '10:00')['appointments'][0]['customer_name'] === 'Juliana Prado'));
    }

    public function test_delivery_order_without_location_still_shows_on_dashboard(): void
    {
        $tenant = $this->productTenant(['locations_enabled' => true]);
        $location = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'active' => true]);
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);
        $date = $this->nextWeekday();

        Appointment::query()->withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'service_id' => $cookie->id,
            'location_id' => null,
            'code' => 'DELIVERY1',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
            'scheduled_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'slots' => 1,
            'price' => 12.00,
            'status' => \App\Enums\AppointmentStatus::Pendente,
            'fulfillment' => FulfillmentType::Entrega,
            'delivery_address' => 'Rua das Flores, 10',
        ]);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, "/painel/dashboard?date={$date}&location={$location->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Dashboard')
                ->where('agenda.is_orders', true)
                ->where('agenda.total', 1)
                ->where('agenda.rows', fn ($rows) => collect($rows)
                    ->firstWhere('time', '10:00')['appointments'][0]['customer_name'] === 'Marina Alves'));
    }

    public function test_service_tenant_still_renders_the_booking_page(): void
    {
        $tenant = $this->makeTenant();
        $this->makeService($tenant);

        $this->get($this->tenantUrl($tenant))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('PublicSite/Booking'));
    }

    public function test_order_totals_sum_items_plus_delivery(): void
    {
        $tenant = $this->productTenant();
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);
        $brownie = $this->makeService($tenant, 1, ['name' => 'Brownie', 'price' => 15]);

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [
                ['service_id' => $cookie->id, 'quantity' => 3],
                ['service_id' => $brownie->id, 'quantity' => 2],
            ],
            'fulfillment' => FulfillmentType::Entrega->value,
            'delivery_address' => 'Rua das Flores, 10',
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ])->assertRedirect();

        $order = Appointment::withoutGlobalScope('tenant')->with('items')->firstOrFail();

        $this->assertSame('76.00', $order->price);
        $this->assertSame('10.00', $order->delivery_fee);
        $this->assertSame(FulfillmentType::Entrega, $order->fulfillment);
        $this->assertSame('Rua das Flores, 10', $order->delivery_address);
        $this->assertCount(2, $order->items);
        $this->assertSame(3, $order->items->firstWhere('name', 'Cookie')->quantity);
    }

    public function test_pickup_has_no_delivery_fee(): void
    {
        $tenant = $this->productTenant();
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $cookie->id, 'quantity' => 2]],
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ])->assertRedirect();

        $order = Appointment::withoutGlobalScope('tenant')->firstOrFail();

        $this->assertSame('24.00', $order->price);
        $this->assertNull($order->delivery_fee);
        $this->assertNull($order->delivery_address);
    }

    public function test_delivery_requires_an_address(): void
    {
        $tenant = $this->productTenant();
        $cookie = $this->makeService($tenant, 1, ['price' => 12]);

        $this->from($this->tenantUrl($tenant))
            ->post($this->tenantUrl($tenant, '/pedido'), [
                'items' => [['service_id' => $cookie->id, 'quantity' => 1]],
                'fulfillment' => FulfillmentType::Entrega->value,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Marina Alves',
                'customer_phone' => '(11) 98811-2233',
            ])
            ->assertSessionHasErrors('delivery_address');

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_delivery_is_refused_when_the_tenant_only_does_pickup(): void
    {
        $tenant = $this->productTenant(['delivery_enabled' => false]);
        $cookie = $this->makeService($tenant, 1, ['price' => 12]);

        $this->from($this->tenantUrl($tenant))
            ->post($this->tenantUrl($tenant, '/pedido'), [
                'items' => [['service_id' => $cookie->id, 'quantity' => 1]],
                'fulfillment' => FulfillmentType::Entrega->value,
                'delivery_address' => 'Rua das Flores, 10',
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Marina Alves',
                'customer_phone' => '(11) 98811-2233',
            ])
            ->assertSessionHasErrors('fulfillment');
    }

    public function test_many_orders_share_the_same_delivery_window(): void
    {
        $tenant = $this->productTenant(['orders_per_window' => 6]);
        $cookie = $this->makeService($tenant, 1, ['price' => 12]);
        $date = $this->nextWeekday();

        foreach (['Marina', 'Renata', 'Paulo'] as $name) {
            $this->post($this->tenantUrl($tenant, '/pedido'), [
                'items' => [['service_id' => $cookie->id, 'quantity' => 1]],
                'fulfillment' => FulfillmentType::Retirada->value,
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'customer_name' => $name,
                'customer_phone' => '(11) 98811-2233',
            ])->assertRedirect();
        }

        $this->assertSame(3, Appointment::withoutGlobalScope('tenant')->count());

        $slots = collect($this->getJson($this->tenantUrl(
            $tenant,
            "/disponibilidade?service={$cookie->id}&date={$date}"
        ))->json('slots'))->keyBy('time');

        $this->assertTrue($slots['10:00']['available']);
        $this->assertSame(3, $slots['10:00']['remaining']);
    }

    public function test_window_is_refused_only_when_capacity_is_reached(): void
    {
        $tenant = $this->productTenant(['orders_per_window' => 2]);
        $cookie = $this->makeService($tenant, 1, ['price' => 12]);
        $date = $this->nextWeekday();

        $payload = [
            'items' => [['service_id' => $cookie->id, 'quantity' => 1]],
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ];

        $this->post($this->tenantUrl($tenant, '/pedido'), $payload)->assertRedirect();
        $this->post($this->tenantUrl($tenant, '/pedido'), $payload)->assertRedirect();

        $this->from($this->tenantUrl($tenant))
            ->post($this->tenantUrl($tenant, '/pedido'), $payload)
            ->assertSessionHasErrors('start_time');

        $this->assertSame(2, Appointment::withoutGlobalScope('tenant')->count());

        $slots = collect($this->getJson($this->tenantUrl(
            $tenant,
            "/disponibilidade?service={$cookie->id}&date={$date}"
        ))->json('slots'))->keyBy('time');

        $this->assertFalse($slots['10:00']['available']);
        $this->assertSame('Janela lotada', $slots['10:00']['reason']);
        $this->assertTrue($slots['10:30']['available']);
    }

    public function test_window_without_limit_never_fills(): void
    {
        $tenant = $this->productTenant(['orders_per_window' => 0]);
        $cookie = $this->makeService($tenant, 1, ['price' => 12]);
        $date = $this->nextWeekday();

        foreach (range(1, 5) as $index) {
            $this->post($this->tenantUrl($tenant, '/pedido'), [
                'items' => [['service_id' => $cookie->id, 'quantity' => 1]],
                'fulfillment' => FulfillmentType::Retirada->value,
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'customer_name' => "Cliente {$index}",
                'customer_phone' => '(11) 98811-2233',
            ])->assertRedirect();
        }

        $this->assertSame(5, Appointment::withoutGlobalScope('tenant')->count());

        $slots = collect($this->getJson($this->tenantUrl(
            $tenant,
            "/disponibilidade?service={$cookie->id}&date={$date}"
        ))->json('slots'))->keyBy('time');

        $this->assertTrue($slots['10:00']['available']);
        $this->assertNull($slots['10:00']['remaining']);
    }

    public function test_service_agenda_stays_exclusive(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        $payload = [
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ];

        $this->post($this->tenantUrl($tenant, '/agendar'), $payload)->assertRedirect();

        $this->from($this->tenantUrl($tenant))
            ->post($this->tenantUrl($tenant, '/agendar'), $payload)
            ->assertSessionHasErrors('start_time');
    }

    public function test_service_tenant_cannot_use_the_order_route(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $service->id, 'quantity' => 1]],
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ])->assertNotFound();
    }

    public function test_product_tenant_cannot_use_the_booking_route(): void
    {
        $tenant = $this->productTenant();
        $cookie = $this->makeService($tenant, 1, ['price' => 12]);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $cookie->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ])->assertNotFound();
    }

    public function test_products_always_take_a_single_slot(): void
    {
        $tenant = $this->productTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/servicos'), [
                'name' => 'Caixa com 12',
                'price' => 90,
                'slots' => 5,
                'color' => '#B45309',
                'active' => true,
                'sort_order' => 0,
            ])
            ->assertRedirect();

        $this->assertSame(1, \App\Models\Service::withoutGlobalScope('tenant')->where('name', 'Caixa com 12')->first()->slots);
    }

    public function test_a_new_order_is_broadcast_to_the_panel(): void
    {
        Event::fake([AppointmentCreated::class]);

        $tenant = $this->productTenant();
        $cookie = $this->makeService($tenant, 1, ['price' => 12]);

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $cookie->id, 'quantity' => 1]],
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ])->assertRedirect();

        Event::assertDispatched(AppointmentCreated::class);
    }

    public function test_a_new_booking_is_broadcast_to_the_panel(): void
    {
        Event::fake([AppointmentCreated::class]);

        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ])->assertRedirect();

        Event::assertDispatched(
            AppointmentCreated::class,
            fn (AppointmentCreated $event) => $event->appointment->customer_name === 'Marina Alves'
        );
    }
}
