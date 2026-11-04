<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\PromotionDiscountType;
use App\Enums\PromotionWindow;
use App\Enums\RecurrenceFrequency;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Promotion;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClubService;
use App\Services\PromotionService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PromotionTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function salon(array $attributes = []): array
    {
        $tenant = $this->makeTenant(array_merge(['slug' => 'salao'], $attributes));
        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure', 'price' => 40]);
        $pedicure = $this->makeService($tenant, 1, ['name' => 'Pedicure', 'price' => 50]);

        return [$tenant, $manicure, $pedicure];
    }

    protected function promotion(Tenant $tenant, array $attributes = [], array $services = []): Promotion
    {
        app(TenantContext::class)->set($tenant);

        $promotion = app(PromotionService::class)->create(array_merge([
            'name' => 'Dia das Mães',
            'discount_type' => PromotionDiscountType::Percentual->value,
            'discount_value' => 20,
            'applies_by' => PromotionWindow::Atendimento->value,
            'starts_on' => '2026-05-04',
            'ends_on' => '2026-05-10',
            'active' => true,
            'service_ids' => array_map(fn (Service $service) => $service->id, $services),
        ], $attributes));

        app(TenantContext::class)->set(null);

        return $promotion;
    }

    protected function book(Tenant $tenant, Service $service, string $date, array $extra = [], string $time = '10:00')
    {
        return $this->post($this->tenantUrl($tenant, '/agendar'), array_merge([
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => $time,
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(11) 98765-4321',
        ], $extra));
    }

    protected function latest(): Appointment
    {
        return Appointment::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    public function test_the_period_label_reads_from_today(): void
    {
        [$tenant] = $this->salon();
        $service = app(PromotionService::class);

        $promotion = $this->promotion($tenant);
        $this->assertSame('Atendimentos de 04/05 a 10/05', $service->periodLabel($promotion, '2026-05-01'));
        $this->assertSame('Atendimentos até 10/05', $service->periodLabel($promotion, '2026-05-06'));
        $this->assertSame('Atendimentos só hoje', $service->periodLabel($promotion, '2026-05-10'));

        $booking = $this->promotion($tenant, ['name' => 'Semana', 'applies_by' => PromotionWindow::Agendamento->value]);
        $this->assertSame('Agendando até 10/05', $service->periodLabel($booking, '2026-05-04'));
    }

    public function test_for_the_period_counts_the_day_of_the_visit(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-04-20 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant);

        $this->book($tenant, $manicure, '2026-05-08')->assertSessionHasNoErrors();
        $inside = $this->latest();
        $this->book($tenant, $manicure, '2026-05-12')->assertSessionHasNoErrors();
        $outside = $this->latest();

        $this->assertEquals(32.0, (float) $inside->price);
        $this->assertEquals(8.0, (float) $inside->discount);
        $this->assertNotNull($inside->promotion_id);
        $this->assertEquals(40.0, (float) $outside->price);
        $this->assertNull($outside->promotion_id);
    }

    public function test_in_the_period_counts_the_day_of_booking(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->promotion($tenant, [
            'name' => 'Black Friday',
            'applies_by' => PromotionWindow::Agendamento->value,
            'starts_on' => '2026-11-27',
            'ends_on' => '2026-11-30',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-11-26 09:00', 'America/Sao_Paulo'));
        $this->book($tenant, $manicure, '2026-12-10')->assertSessionHasNoErrors();
        $this->assertNull($this->latest()->promotion_id);

        $this->travelTo(CarbonImmutable::parse('2026-11-28 09:00', 'America/Sao_Paulo'));
        $this->book($tenant, $manicure, '2026-12-15')->assertSessionHasNoErrors();
        $this->assertEquals(32.0, (float) $this->latest()->price);
    }

    public function test_a_fixed_discount_never_goes_below_zero_and_only_selected_services_count(): void
    {
        [$tenant, $manicure, $pedicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant, ['discount_type' => PromotionDiscountType::Valor->value, 'discount_value' => 60], [$pedicure]);

        $this->book($tenant, $manicure, '2026-05-06')->assertSessionHasNoErrors();
        $this->assertNull($this->latest()->promotion_id);

        $this->book($tenant, $pedicure, '2026-05-07')->assertSessionHasNoErrors();
        $this->assertEquals(0.0, (float) $this->latest()->price);
        $this->assertEquals(50.0, (float) $this->latest()->discount);
    }

    public function test_a_coupon_promotion_needs_the_code_and_a_wrong_code_is_refused(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant, ['code' => 'maes15', 'discount_value' => 15]);

        $this->book($tenant, $manicure, '2026-05-06')->assertSessionHasNoErrors();
        $this->assertNull($this->latest()->promotion_id);

        $this->book($tenant, $manicure, '2026-05-06', ['coupon' => 'ERRADO'], '11:00')
            ->assertSessionHasErrors(['coupon' => PromotionService::INVALID_COUPON]);

        $this->book($tenant, $manicure, '2026-05-06', ['coupon' => ' Maes15 '], '12:00')->assertSessionHasNoErrors();
        $this->assertEquals(34.0, (float) $this->latest()->price);
    }

    public function test_the_biggest_discount_wins_and_the_limit_stops_the_promotion(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant, ['name' => 'Pequena', 'discount_value' => 10]);
        $big = $this->promotion($tenant, ['name' => 'Grande', 'discount_value' => 30, 'max_uses' => 1]);

        $this->book($tenant, $manicure, '2026-05-06')->assertSessionHasNoErrors();
        $first = $this->latest();
        $this->assertSame($big->id, $first->promotion_id);

        $this->book($tenant, $manicure, '2026-05-06', [], '11:00')->assertSessionHasNoErrors();
        $this->assertEquals(36.0, (float) $this->latest()->price);

        $first->update(['status' => AppointmentStatus::Cancelado]);
        $this->book($tenant, $manicure, '2026-05-06', [], '12:00')->assertSessionHasNoErrors();
        $this->assertSame($big->id, $this->latest()->promotion_id);
    }

    public function test_an_order_discounts_only_the_items_in_the_promotion_and_never_the_delivery_fee(): void
    {
        $tenant = $this->makeTenant(['slug' => 'doces', 'mode' => TenantMode::Produtos, 'orders_per_window' => 10, 'delivery_enabled' => true, 'delivery_fee' => 12]);
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 10]);
        $cake = $this->makeService($tenant, 1, ['name' => 'Bolo', 'price' => 50]);
        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant, ['discount_value' => 50], [$cookie]);

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $cookie->id, 'quantity' => 4], ['service_id' => $cake->id, 'quantity' => 1]],
            'fulfillment' => FulfillmentType::Entrega->value,
            'delivery_address' => 'Rua A, 1',
            'scheduled_date' => '2026-05-06',
            'start_time' => '10:00',
            'customer_name' => 'Juliana',
            'customer_phone' => '(11) 98765-4321',
        ])->assertSessionHasNoErrors();

        $order = $this->latest();
        $this->assertEquals(20.0, (float) $order->discount);
        $this->assertEquals(82.0, (float) $order->price);
    }

    public function test_a_visit_covered_by_the_club_drops_the_promotion(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant);

        app(TenantContext::class)->set($tenant);
        $customer = Customer::create(['tenant_id' => $tenant->id, 'phone' => '11987654321', 'name' => 'Juliana Alves']);
        $clubs = app(ClubService::class);
        $clubs->enroll($customer, $clubs->create(['name' => 'Clube', 'price' => 100, 'uses_per_cycle' => null, 'active' => true, 'service_ids' => [$manicure->id]]));
        app(TenantContext::class)->set(null);

        $this->book($tenant, $manicure, '2026-05-06')->assertSessionHasNoErrors();
        $appointment = $this->latest();

        $this->assertNotNull($appointment->club_membership_id);
        $this->assertNull($appointment->promotion_id);
        $this->assertEquals(40.0, (float) $appointment->price);
    }

    public function test_panel_bookings_get_the_automatic_promotion_date_by_date(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-04-30 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $manicure->id,
                'scheduled_date' => '2026-05-03',
                'start_time' => '10:00',
                'customer_name' => 'Cliente Fixa',
                'customer_phone' => '(11) 98765-4321',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 2,
            ])
            ->assertSessionHasNoErrors();

        $prices = Appointment::withoutGlobalScope('tenant')->orderBy('scheduled_date')->pluck('price')->map(fn ($price) => (float) $price)->all();

        $this->assertSame([40.0, 32.0], $prices);
    }

    public function test_the_public_quote_checks_the_coupon_and_the_page_never_shows_codes(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant, ['name' => 'Automática', 'discount_value' => 10]);
        $this->promotion($tenant, ['name' => 'Secreta', 'code' => 'SEGREDO', 'discount_value' => 25]);

        $this->postJson($this->tenantUrl($tenant, '/promocao/previa'), ['service_id' => $manicure->id, 'scheduled_date' => '2026-05-06'])
            ->assertOk()
            ->assertJson(['promotion' => 'Automática', 'discount' => 4, 'code_valid' => null]);

        $this->postJson($this->tenantUrl($tenant, '/promocao/previa'), ['service_id' => $manicure->id, 'scheduled_date' => '2026-05-06', 'coupon' => 'segredo'])
            ->assertJson(['promotion' => 'Secreta', 'discount' => 10, 'code_valid' => true]);

        $this->postJson($this->tenantUrl($tenant, '/promocao/previa'), ['service_id' => $manicure->id, 'scheduled_date' => '2026-05-06', 'coupon' => 'NADA'])
            ->assertJson(['code_valid' => false, 'message' => PromotionService::INVALID_COUPON]);

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('promotions', 1)
                ->where('promotions.0.name', 'Automática')
                ->where('promotions.0.label', '-10%')
                ->where('hasCoupons', true)
            )
            ->assertDontSee('SEGREDO');
    }

    public function test_the_confirmation_shows_the_discount(): void
    {
        [$tenant, $manicure] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 09:00', 'America/Sao_Paulo'));
        $this->promotion($tenant);
        $this->book($tenant, $manicure, '2026-05-06')->assertSessionHasNoErrors();

        $this->get($this->tenantUrl($tenant, '/agendamento/'.$this->latest()->code))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('appointment.promotion', 'Dia das Mães')
                ->where('appointment.discount', '8.00')
            );
    }

    public function test_the_owner_manages_promotions_and_staff_cannot(): void
    {
        [$tenant, $manicure] = $this->salon();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/promocoes'), [
                'name' => 'Namorados',
                'discount_type' => PromotionDiscountType::Percentual->value,
                'discount_value' => 150,
                'applies_by' => PromotionWindow::Atendimento->value,
                'starts_on' => '2026-06-06',
                'ends_on' => '2026-06-01',
                'code' => 'com espaço',
            ])
            ->assertSessionHasErrors(['discount_value', 'ends_on', 'code']);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/promocoes'), [
                'name' => 'Namorados',
                'discount_type' => PromotionDiscountType::Percentual->value,
                'discount_value' => 15,
                'applies_by' => PromotionWindow::Atendimento->value,
                'starts_on' => '2026-06-06',
                'ends_on' => '2026-06-12',
                'code' => 'amor',
                'service_ids' => [$manicure->id],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('AMOR', Promotion::withoutGlobalScope('tenant')->firstOrFail()->code);

        $staff = User::factory()->staffOf($tenant)->create();
        $this->actingAs($staff)->get($this->tenantUrl($tenant, '/painel/promocoes'))->assertForbidden();

        $other = $this->makeTenant(['slug' => 'outro']);
        $promotion = Promotion::withoutGlobalScope('tenant')->firstOrFail();
        $this->actingAs($this->makeOwner($other))
            ->get($this->tenantUrl($other, "/painel/promocoes/{$promotion->id}/editar"))
            ->assertNotFound();
    }

    public function test_the_ready_made_dates_point_to_the_next_occasion(): void
    {
        $occasions = collect(app(PromotionService::class)->occasions(CarbonImmutable::parse('2026-09-29')))->keyBy('name');

        $this->assertSame(['2026-11-27', '2026-11-30'], [$occasions['Black Friday']['starts_on'], $occasions['Black Friday']['ends_on']]);
        $this->assertSame('2027-05-09', $occasions['Dia das Mães']['ends_on']);
        $this->assertSame(['2026-10-06', '2026-10-12'], [$occasions['Dia das Crianças']['starts_on'], $occasions['Dia das Crianças']['ends_on']]);
    }
}
