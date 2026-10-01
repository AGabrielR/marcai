<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ClubMembershipStatus;
use App\Enums\FulfillmentType;
use App\Enums\TenantMode;
use App\Events\ClubAlert;
use App\Models\Appointment;
use App\Models\ClubMembership;
use App\Models\ClubStandingOrder;
use App\Models\Customer;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClubService;
use App\Services\StandingOrderService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TenantTestCase;

class ClubStandingOrderTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-05 06:10:00', 'America/Sao_Paulo'));
    }

    protected function standing(): StandingOrderService
    {
        return app(StandingOrderService::class);
    }

    protected function shop(array $attributes = []): array
    {
        $tenant = $this->makeTenant(array_merge([
            'slug' => 'padaria',
            'mode' => TenantMode::Produtos,
            'delivery_enabled' => true,
            'delivery_fee' => 10,
            'orders_per_window' => 2,
            'min_notice_minutes' => 0,
        ], $attributes));
        app(TenantContext::class)->set($tenant);

        $pao = $this->makeService($tenant, 1, ['name' => 'Pão caseiro', 'price' => 20]);
        $bolo = $this->makeService($tenant, 1, ['name' => 'Bolo', 'price' => 50]);
        $customer = Customer::create(['tenant_id' => $tenant->id, 'phone' => '11987654321', 'name' => 'Maria Souza']);
        $plan = app(ClubService::class)->create([
            'name' => 'Clube do Pão',
            'price' => 80,
            'uses_per_cycle' => 8,
            'active' => true,
            'service_ids' => [$pao->id],
        ]);
        $membership = app(ClubService::class)->enroll($customer, $plan);

        return [$tenant, $pao, $bolo, $customer, $membership];
    }

    protected function friday(ClubMembership $membership, Service $product, int $quantity = 2, array $extra = []): ClubStandingOrder
    {
        return $this->standing()->create($membership, array_merge([
            'weekday' => 5,
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Retirada->value,
            'items' => [['service_id' => $product->id, 'quantity' => $quantity]],
        ], $extra));
    }

    protected function orders(): \Illuminate\Support\Collection
    {
        return Appointment::withoutGlobalScope('tenant')->with('items')->orderBy('scheduled_date')->get();
    }

    public function test_creating_a_standing_order_books_the_next_week_once(): void
    {
        [$tenant, $pao, , , $membership] = $this->shop();

        $standing = $this->friday($membership, $pao);

        $orders = $this->orders();
        $this->assertCount(1, $orders);
        $this->assertSame('2026-10-09', $orders[0]->scheduled_date->toDateString());
        $this->assertSame('10:00:00', $orders[0]->start_time);
        $this->assertSame($standing->id, $orders[0]->club_standing_order_id);
        $this->assertSame(AppointmentStatus::Confirmado, $orders[0]->status);
        $this->assertSame($membership->id, $orders[0]->club_membership_id);
        $this->assertSame(2, $orders[0]->items->first()->club_quantity);
        $this->assertSame(0.0, $orders[0]->amountDue());

        $this->artisan('clube:pedidos-fixos')->assertSuccessful();
        $this->assertCount(1, $this->orders());

        $this->travel(7)->days();
        $this->artisan('clube:pedidos-fixos')->assertSuccessful();
        $this->assertSame(['2026-10-09', '2026-10-16'], $this->orders()->map(fn ($order) => $order->scheduled_date->toDateString())->all());
    }

    public function test_a_full_window_is_skipped_and_the_owner_is_warned(): void
    {
        Event::fake([ClubAlert::class]);
        [$tenant, $pao, , , $membership] = $this->shop(['orders_per_window' => 1]);
        $other = $this->makeService($tenant, 1, ['name' => 'Focaccia', 'price' => 30]);

        app(\App\Services\OrderService::class)->place($tenant, [
            'items' => [['service_id' => $other->id, 'quantity' => 1]],
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => '2026-10-09',
            'start_time' => '10:00',
            'customer_name' => 'Outra Pessoa',
            'customer_phone' => '(11) 91234-5678',
        ], fromPanel: true);

        $standing = $this->friday($membership, $pao);
        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->where('club_standing_order_id', $standing->id)->count());

        $this->artisan('clube:pedidos-fixos')->assertSuccessful();

        Event::assertDispatched(ClubAlert::class, fn (ClubAlert $alert) => $alert->tenant->is($tenant)
            && count($alert->skipped) === 1
            && str_contains($alert->skipped[0], 'Maria Souza')
            && str_contains($alert->body(), 'Pedido fixo não criado')
            && $alert->url() === '/painel/clube?aba=membros');
    }

    public function test_a_closed_day_is_skipped_without_stopping_the_others(): void
    {
        [$tenant, $pao, , , $membership] = $this->shop();
        ScheduleBlock::create(['tenant_id' => $tenant->id, 'starts_on' => '2026-10-09', 'ends_on' => '2026-10-09', 'reason' => 'Feriado']);

        $this->friday($membership, $pao);
        $this->friday($membership, $pao, 1, ['weekday' => 4]);

        $this->assertSame(['2026-10-08'], $this->orders()->map(fn ($order) => $order->scheduled_date->toDateString())->all());
    }

    public function test_prices_are_todays_and_inactive_products_leave_the_order(): void
    {
        [$tenant, $pao, $bolo, , $membership] = $this->shop();
        $standing = $this->standing()->create($membership, [
            'weekday' => 5,
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Retirada->value,
            'items' => [['service_id' => $pao->id, 'quantity' => 1], ['service_id' => $bolo->id, 'quantity' => 1]],
        ]);
        Appointment::withoutGlobalScope('tenant')->get()->each->forceDelete();

        $bolo->update(['price' => 60]);
        $pao->update(['active' => false]);
        $this->standing()->generateFor($standing->refresh());

        $order = $this->orders()->first();
        $this->assertCount(1, $order->items);
        $this->assertSame('Bolo', $order->items->first()->name);
        $this->assertSame('60.00', $order->price);
    }

    public function test_a_paused_membership_or_a_paused_standing_order_generates_nothing(): void
    {
        [$tenant, $pao, , , $membership] = $this->shop();
        $standing = $this->friday($membership, $pao);
        Appointment::withoutGlobalScope('tenant')->get()->each->forceDelete();

        app(ClubService::class)->changeStatus($membership, ClubMembershipStatus::Pausada);
        $this->artisan('clube:pedidos-fixos')->assertSuccessful();
        $this->assertCount(0, $this->orders());

        app(ClubService::class)->changeStatus($membership->refresh(), ClubMembershipStatus::Ativa);
        $this->standing()->toggleActive($standing->refresh());
        $this->standing()->toggleActive($standing->refresh());
        $this->assertCount(1, $this->orders());

        $this->standing()->toggleActive($standing->refresh());
        Appointment::withoutGlobalScope('tenant')->get()->each->forceDelete();
        $this->artisan('clube:pedidos-fixos')->assertSuccessful();
        $this->assertCount(0, $this->orders());
    }

    public function test_a_cancelled_week_is_not_booked_again(): void
    {
        [$tenant, $pao, , , $membership] = $this->shop();
        $this->friday($membership, $pao);
        $this->orders()->first()->update(['status' => AppointmentStatus::Cancelado]);

        $this->artisan('clube:pedidos-fixos')->assertSuccessful();

        $this->assertCount(1, $this->orders());
    }

    public function test_the_owner_manages_standing_orders_and_staff_cannot(): void
    {
        [$tenant, $pao, , , $membership] = $this->shop();
        app(TenantContext::class)->set(null);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, "/painel/clube/membros/{$membership->id}/pedidos-fixos/novo"))->assertOk();

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/clube/membros/{$membership->id}/pedidos-fixos"), [
            'weekday' => 5,
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Entrega->value,
            'delivery_address' => 'Rua das Flores, 120',
            'items' => [['service_id' => $pao->id, 'quantity' => 2]],
        ])->assertRedirect('/painel/clube?aba=membros');

        $standing = ClubStandingOrder::withoutGlobalScope('tenant')->firstOrFail();
        $this->assertSame('Rua das Flores, 120', $standing->delivery_address);
        $this->assertSame('Rua das Flores, 120', $this->orders()->first()->delivery_address);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/clube?aba=membros'))
            ->assertInertia(fn ($page) => $page->where('members.0.standing_orders.0.label', 'Toda sexta, 10:00 · Entrega'));

        $staff = User::factory()->staffOf($tenant)->create();
        $this->actingAs($staff)->get($this->tenantUrl($tenant, "/painel/clube/pedidos-fixos/{$standing->id}/editar"))->assertForbidden();

        $this->actingAs($owner)->delete($this->tenantUrl($tenant, "/painel/clube/pedidos-fixos/{$standing->id}"))->assertRedirect();
        $this->assertSoftDeleted($standing);
    }

    public function test_a_standing_order_from_another_business_is_not_reachable(): void
    {
        [$tenant, $pao, , , $membership] = $this->shop();
        $standing = $this->friday($membership, $pao);
        $other = $this->makeTenant(['slug' => 'outra', 'mode' => TenantMode::Produtos]);
        app(TenantContext::class)->set(null);

        $this->actingAs($this->makeOwner($other))->get($this->tenantUrl($other, "/painel/clube/pedidos-fixos/{$standing->id}/editar"))->assertNotFound();
        $this->actingAs($this->makeOwner($other))->get($this->tenantUrl($other, "/painel/clube/membros/{$membership->id}/pedidos-fixos/novo"))->assertNotFound();
    }

    public function test_a_product_from_another_business_is_refused(): void
    {
        [$tenant, $pao, , , $membership] = $this->shop();
        $other = $this->makeTenant(['slug' => 'outra', 'mode' => TenantMode::Produtos]);
        $foreign = $this->makeService($other, 1, ['name' => 'Alheio']);
        app(TenantContext::class)->set(null);

        $this->actingAs($this->makeOwner($tenant))->post($this->tenantUrl($tenant, "/painel/clube/membros/{$membership->id}/pedidos-fixos"), [
            'weekday' => 5,
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Retirada->value,
            'items' => [['service_id' => $foreign->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('items.0.service_id');

        $this->assertSame(0, ClubStandingOrder::withoutGlobalScope('tenant')->count());
    }
}
