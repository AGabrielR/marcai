<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ClubMembershipStatus;
use App\Enums\FulfillmentType;
use App\Enums\PromotionDiscountType;
use App\Enums\PromotionWindow;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\ClubMembership;
use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\ClubService;
use App\Services\CustomerService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PromotionService;
use App\Services\ReportService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ClubOrderTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function clubs(): ClubService
    {
        return app(ClubService::class);
    }

    protected function shop(): array
    {
        $tenant = $this->makeTenant([
            'slug' => 'padaria',
            'mode' => TenantMode::Produtos,
            'delivery_enabled' => true,
            'delivery_fee' => 10,
            'orders_per_window' => 10,
            'phone' => '(11) 3333-1010',
        ]);
        app(TenantContext::class)->set($tenant);

        $bolo = $this->makeService($tenant, 1, ['name' => 'Bolo', 'price' => 50]);
        $pao = $this->makeService($tenant, 1, ['name' => 'Pão', 'price' => 20]);
        $customer = Customer::create(['tenant_id' => $tenant->id, 'phone' => '11987654321', 'name' => 'Juliana Alves']);

        return [$tenant, $bolo, $pao, $customer];
    }

    protected function plan(array $products, ?int $items = 4, bool $includesDelivery = false, array $extra = []): ClubPlan
    {
        return $this->clubs()->create(array_merge([
            'name' => 'Clube do Bolo',
            'price' => 150,
            'uses_per_cycle' => $items,
            'includes_delivery' => $includesDelivery,
            'active' => true,
            'service_ids' => array_map(fn (Service $product) => $product->id, $products),
        ], $extra));
    }

    protected function order(Tenant $tenant, array $items, array $extra = [], bool $fromPanel = false): Appointment
    {
        return app(OrderService::class)->place($tenant, array_merge([
            'items' => array_map(fn ($pair) => ['service_id' => $pair[0]->id, 'quantity' => $pair[1]], $items),
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(11) 98765-4321',
        ], $extra), $fromPanel)->load('items');
    }

    public function test_items_are_covered_up_to_the_monthly_limit_and_the_rest_is_paid(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $membership = $this->clubs()->enroll($customer, $this->plan([$bolo], 4));

        $first = $this->order($tenant, [[$bolo, 3], [$pao, 2]]);

        $this->assertSame($membership->id, $first->club_membership_id);
        $this->assertSame(3, $first->items->firstWhere('service_id', $bolo->id)->club_quantity);
        $this->assertSame(0, $first->items->firstWhere('service_id', $pao->id)->club_quantity);
        $this->assertSame('190.00', $first->price);
        $this->assertSame('150.00', $first->club_amount);
        $this->assertSame(40.0, $first->amountDue());

        $second = $this->order($tenant, [[$bolo, 3]], ['start_time' => '11:00']);

        $this->assertSame(1, $second->items->first()->club_quantity);
        $this->assertSame('50.00', $second->club_amount);
        $this->assertSame(100.0, $second->amountDue());
        $this->assertSame(4, $this->clubs()->used($membership->refresh(), $second->scheduled_date->toDateString()));

        $third = $this->order($tenant, [[$bolo, 1]], ['start_time' => '12:00']);

        $this->assertNull($third->club_membership_id);
        $this->assertNull($third->club_amount);
        $this->assertSame(50.0, $third->amountDue());
    }

    public function test_an_unlimited_plan_covers_every_covered_item(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $this->clubs()->enroll($customer, $this->plan([$bolo, $pao], null));

        $order = $this->order($tenant, [[$bolo, 5], [$pao, 7]]);

        $this->assertSame('390.00', $order->club_amount);
        $this->assertSame(0.0, $order->amountDue());
    }

    public function test_the_delivery_fee_is_covered_only_when_the_plan_includes_it(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $delivery = ['fulfillment' => FulfillmentType::Entrega->value, 'delivery_address' => 'Rua das Flores, 10'];

        $withFee = $this->clubs()->enroll($customer, $this->plan([$bolo], null, includesDelivery: true));
        $covered = $this->order($tenant, [[$bolo, 1]], $delivery);

        $this->assertSame('60.00', $covered->price);
        $this->assertSame('60.00', $covered->club_amount);
        $this->assertSame(0.0, $covered->amountDue());

        $this->clubs()->changeStatus($withFee, ClubMembershipStatus::Cancelada);
        $this->clubs()->enroll($customer, $this->plan([$bolo], null, extra: ['name' => 'Clube sem entrega']));
        $charged = $this->order($tenant, [[$bolo, 1]], $delivery + ['start_time' => '11:00']);

        $this->assertSame('50.00', $charged->club_amount);
        $this->assertSame(10.0, $charged->amountDue());
    }

    public function test_an_order_without_covered_items_is_not_touched_by_the_club(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $this->clubs()->enroll($customer, $this->plan([$bolo], 4, includesDelivery: true));

        $order = $this->order($tenant, [[$pao, 2]], ['fulfillment' => FulfillmentType::Entrega->value, 'delivery_address' => 'Rua A, 1']);

        $this->assertNull($order->club_membership_id);
        $this->assertSame(50.0, $order->amountDue());
    }

    public function test_the_plan_days_and_hours_are_checked_against_the_delivery_window(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $date = CarbonImmutable::parse($this->nextWeekday(3));
        $this->clubs()->enroll($customer, $this->plan([$bolo], 4, extra: ['weekdays' => [3], 'starts_at' => '09:00', 'ends_at' => '12:00']));

        $inside = $this->order($tenant, [[$bolo, 1]], ['scheduled_date' => $date->toDateString(), 'start_time' => '10:00']);
        $late = $this->order($tenant, [[$bolo, 1]], ['scheduled_date' => $date->toDateString(), 'start_time' => '15:00']);
        $otherDay = $this->order($tenant, [[$bolo, 1]], ['scheduled_date' => $date->addDay()->toDateString(), 'start_time' => '10:00']);

        $this->assertNotNull($inside->club_membership_id);
        $this->assertNull($late->club_membership_id);
        $this->assertNull($otherDay->club_membership_id);
    }

    public function test_a_promotion_only_discounts_what_the_club_did_not_cover(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $today = CarbonImmutable::now($tenant->timezone);
        app(PromotionService::class)->create([
            'name' => 'Semana do Bolo',
            'discount_type' => PromotionDiscountType::Percentual->value,
            'discount_value' => 20,
            'applies_by' => PromotionWindow::Atendimento->value,
            'starts_on' => $today->toDateString(),
            'ends_on' => $today->addDays(60)->toDateString(),
            'active' => true,
            'service_ids' => [],
        ]);
        $this->clubs()->enroll($customer, $this->plan([$bolo], 1));

        $order = $this->order($tenant, [[$bolo, 2]]);

        $this->assertSame('10.00', $order->discount);
        $this->assertSame('90.00', $order->price);
        $this->assertSame('50.00', $order->club_amount);
        $this->assertSame(40.0, $order->amountDue());
    }

    public function test_pausing_releases_future_orders_and_reactivating_covers_them_again(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $membership = $this->clubs()->enroll($customer, $this->plan([$bolo], 4));
        $order = $this->order($tenant, [[$bolo, 2]]);

        $this->clubs()->changeStatus($membership, ClubMembershipStatus::Pausada);
        $order->refresh()->load('items');

        $this->assertNull($order->club_membership_id);
        $this->assertNull($order->club_amount);
        $this->assertSame(0, $order->items->first()->club_quantity);

        $this->clubs()->changeStatus($membership, ClubMembershipStatus::Ativa);
        $order->refresh()->load('items');

        $this->assertSame($membership->id, $order->club_membership_id);
        $this->assertSame(2, $order->items->first()->club_quantity);
    }

    public function test_cancelling_an_order_gives_the_items_back(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $membership = $this->clubs()->enroll($customer, $this->plan([$bolo], 2));
        $order = $this->order($tenant, [[$bolo, 2]]);

        $this->assertSame(2, $this->clubs()->used($membership, $order->scheduled_date->toDateString()));

        $order->update(['status' => AppointmentStatus::Cancelado]);

        $this->assertSame(0, $this->clubs()->used($membership, $order->scheduled_date->toDateString()));
        $this->assertSame(2, $this->order($tenant, [[$bolo, 2]], ['start_time' => '11:00'])->items->first()->club_quantity);
    }

    public function test_reports_payments_and_customer_spending_count_only_what_the_customer_pays(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $this->clubs()->enroll($customer, $this->plan([$bolo], 4));
        $order = $this->order($tenant, [[$bolo, 1], [$pao, 1]]);
        $order->update(['status' => AppointmentStatus::Concluido, 'scheduled_date' => CarbonImmutable::now($tenant->timezone)->toDateString()]);

        $pending = app(PaymentService::class)->pending($tenant);
        $this->assertCount(1, $pending);
        $this->assertSame(20.0, app(PaymentService::class)->summary($tenant)['total']);

        $report = app(ReportService::class)->forTenant($tenant);
        $this->assertSame('daily', $report['periods'][0]['key']);
        $this->assertSame(20.0, $report['periods'][0]['revenue']);

        $this->assertSame(20.0, app(CustomerService::class)->summary($customer)['spent']);

        $order->update(['paid_at' => now()]);
        $this->assertCount(0, app(PaymentService::class)->pending($tenant));
    }

    public function test_an_order_typed_in_the_panel_is_covered_too(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $membership = $this->clubs()->enroll($customer, $this->plan([$bolo], 4));

        $order = $this->order($tenant, [[$bolo, 1]], fromPanel: true);

        $this->assertSame($membership->id, $order->club_membership_id);
        $this->assertSame(0.0, $order->amountDue());
    }

    public function test_a_public_order_by_a_member_is_covered_but_the_public_pages_show_nothing_of_it(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $this->clubs()->enroll($customer, $this->plan([$bolo], 4, includesDelivery: true));
        app(TenantContext::class)->set(null);

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $bolo->id, 'quantity' => 1]],
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Alguém Qualquer',
            'customer_phone' => '(11) 98765-4321',
        ])->assertRedirect();

        $order = Appointment::withoutGlobalScope('tenant')->firstOrFail();
        $this->assertNotNull($order->club_membership_id);

        $this->get($this->tenantUrl($tenant, "/agendamento/{$order->code}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('appointment.price', '50.00')
                ->missing('appointment.club')
                ->missing('appointment.amount_due')
                ->where('appointment.items.0.quantity', 1)
                ->missing('appointment.items.0.club_quantity'));

        $this->get($this->tenantUrl($tenant))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/Order')
                ->where('clubs.0.uses_label', '4 itens por mês')
                ->where('clubs.0.includes_delivery', true)
                ->where('clubs.0.service_ids', [$bolo->id]));
    }

    public function test_the_shop_owner_creates_a_plan_with_delivery_and_a_salon_never_gets_it(): void
    {
        [$tenant, $bolo] = $this->shop();
        app(TenantContext::class)->set(null);

        $this->actingAs($this->makeOwner($tenant))->post($this->tenantUrl($tenant, '/painel/clube'), [
            'name' => 'Clube do Bolo',
            'price' => 150,
            'limited' => true,
            'uses_per_cycle' => 4,
            'includes_delivery' => true,
            'restricted' => false,
            'active' => true,
            'service_ids' => [$bolo->id],
        ])->assertRedirect();

        $this->assertTrue(ClubPlan::withoutGlobalScope('tenant')->firstOrFail()->includes_delivery);

        $salon = $this->makeTenant(['slug' => 'salao']);
        $manicure = $this->makeService($salon, 1, ['name' => 'Manicure']);

        $this->actingAs($this->makeOwner($salon))->post($this->tenantUrl($salon, '/painel/clube'), [
            'name' => 'Clube da Unha',
            'price' => 120,
            'limited' => true,
            'uses_per_cycle' => 4,
            'includes_delivery' => true,
            'restricted' => false,
            'active' => true,
            'service_ids' => [$manicure->id],
        ])->assertRedirect();

        $this->assertFalse(ClubPlan::withoutGlobalScope('tenant')->where('tenant_id', $salon->id)->firstOrFail()->includes_delivery);
    }

    public function test_the_panel_shows_how_much_of_the_order_the_club_paid(): void
    {
        [$tenant, $bolo, $pao, $customer] = $this->shop();
        $this->clubs()->enroll($customer, $this->plan([$bolo], 4));
        $order = $this->order($tenant, [[$bolo, 1], [$pao, 2]]);
        app(TenantContext::class)->set(null);

        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('history.0.id', $order->id)
                ->where('history.0.amount_due', 40)
                ->where('history.0.club.items_covered', 1)
                ->where('history.0.club.items_total', 3));
    }
}
