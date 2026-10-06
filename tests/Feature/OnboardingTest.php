<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\BookingChannel;
use App\Enums\FulfillmentType;
use App\Enums\RecurrenceFrequency;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ReportService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class OnboardingTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function freshTenant(array $attributes = []): Tenant
    {
        return Tenant::factory()->create(array_merge([
            'slug' => 'novo',
            'phone' => null,
            'logo_path' => null,
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 0,
        ], $attributes));
    }

    protected function stepsOf($page): array
    {
        return collect($page->toArray()['props']['onboarding']['steps'])->mapWithKeys(fn ($step) => [$step['key'] => $step['done']])->all();
    }

    public function test_a_new_owner_sees_what_is_missing_and_staff_never_does(): void
    {
        config(['webpush.enabled' => false]);
        $tenant = $this->freshTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onboarding.done', 0)
                ->where('onboarding.total', 6)
                ->where('onboarding.steps.0.key', 'catalog')
                ->where('onboarding.steps.1.href', '/painel/configuracoes?aba=hours'));

        $this->actingAs(User::factory()->staffOf($tenant)->create())->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('onboarding', null)->where('weekSummary', null));
    }

    public function test_steps_turn_done_as_the_business_gets_ready_and_the_card_leaves_when_all_are_done(): void
    {
        config(['webpush.enabled' => false]);
        $tenant = $this->freshTenant();
        $owner = $this->makeOwner($tenant);
        $service = $this->makeService($tenant);

        foreach (range(0, 6) as $weekday) {
            BusinessHour::factory()->create(['tenant_id' => $tenant->id, 'weekday' => $weekday, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00']);
        }

        $tenant->update(['phone' => '(11) 3333-1010', 'logo_path' => 'tenants/logo.png']);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/divulgar/compartilhado'))->assertRedirect();
        $this->assertNotNull($tenant->refresh()->link_shared_at);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('onboarding.done', 5));

        app(TenantContext::class)->set(null);
        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();
        app(TenantContext::class)->set(null);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('onboarding', null));
    }

    public function test_the_owner_can_hide_the_steps_and_staff_cannot(): void
    {
        $tenant = $this->freshTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs(User::factory()->staffOf($tenant)->create())
            ->post($this->tenantUrl($tenant, '/painel/primeiros-passos/esconder'))->assertForbidden();

        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/primeiros-passos/esconder'))->assertRedirect();

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('onboarding', null));
    }

    public function test_every_creation_path_records_where_the_booking_came_from(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $owner = $this->makeOwner($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Pelo Site',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();
        app(TenantContext::class)->set(null);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '11:00',
            'customer_name' => 'Pelo Painel',
            'customer_phone' => '(11) 98888-0000',
            'frequency' => RecurrenceFrequency::Semanal->value,
            'occurrences' => 1,
        ])->assertRedirect();

        $this->assertSame(BookingChannel::Site, Appointment::withoutGlobalScope('tenant')->where('customer_name', 'Pelo Site')->first()->channel);
        $this->assertSame(BookingChannel::Painel, Appointment::withoutGlobalScope('tenant')->where('customer_name', 'Pelo Painel')->first()->channel);

        $shop = $this->makeTenant(['slug' => 'doces', 'mode' => TenantMode::Produtos, 'orders_per_window' => 5]);
        $cookie = $this->makeService($shop, 1, ['name' => 'Cookie', 'price' => 10]);
        app(TenantContext::class)->set(null);

        $this->post($this->tenantUrl($shop, '/pedido'), [
            'items' => [['service_id' => $cookie->id, 'quantity' => 2]],
            'fulfillment' => FulfillmentType::Retirada->value,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Pedido Site',
            'customer_phone' => '(11) 97777-0000',
        ])->assertRedirect();

        $this->assertSame(BookingChannel::Site, Appointment::withoutGlobalScope('tenant')->where('customer_name', 'Pedido Site')->first()->channel);
    }

    public function test_the_promote_page_has_the_link_and_a_qr_code_only_for_the_owner(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, '/painel/divulgar'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Promote')
                ->where('url', $tenant->url)
                ->where('displayUrl', fn ($url) => ! str_starts_with($url, 'http'))
                ->where('qr', fn ($svg) => str_starts_with($svg, '<svg') && str_contains($svg, '</svg>'))
                ->where('shared', false));

        $this->actingAs(User::factory()->staffOf($tenant)->create())->get($this->tenantUrl($tenant, '/painel/divulgar'))->assertForbidden();
    }

    public function test_the_week_summary_counts_this_week_against_the_last(): void
    {
        $tenant = $this->makeTenant();
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte', 'price' => 50]);
        $barba = $this->makeService($tenant, 1, ['name' => 'Barba', 'price' => 30]);
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        $make = function (array $attributes) use ($tenant, $corte) {
            return Appointment::factory()->create(array_merge([
                'tenant_id' => $tenant->id,
                'service_id' => $corte->id,
                'price' => 50,
                'status' => AppointmentStatus::Confirmado,
            ], $attributes));
        };

        $make(['scheduled_date' => $today->toDateString(), 'status' => AppointmentStatus::Concluido, 'channel' => BookingChannel::Site, 'created_at' => $today->subDays(2)]);
        $make(['scheduled_date' => $today->subDay()->toDateString(), 'status' => AppointmentStatus::Concluido, 'channel' => BookingChannel::Painel, 'created_at' => $today->subDays(3)]);
        $make(['scheduled_date' => $today->addDays(2)->toDateString(), 'service_id' => $barba->id, 'channel' => BookingChannel::Site, 'created_at' => $today->subDay()]);
        $make(['scheduled_date' => $today->subDays(8)->toDateString(), 'status' => AppointmentStatus::Concluido, 'created_at' => $today->subDays(9)]);
        $make(['scheduled_date' => $today->subDays(2)->toDateString(), 'status' => AppointmentStatus::Cancelado, 'created_at' => $today->subDays(4)]);
        Customer::create(['tenant_id' => $tenant->id, 'phone' => '11987654321', 'name' => 'Nova Cliente']);

        $summary = app(ReportService::class)->weekSummary($tenant);

        $this->assertSame(3, $summary['received']);
        $this->assertSame(1, $summary['received_previous']);
        $this->assertSame(2, $summary['via_site']);
        $this->assertSame(100.0, $summary['revenue']);
        $this->assertSame(50.0, $summary['revenue_previous']);
        $this->assertSame(1, $summary['new_customers']);
        $this->assertSame(1, $summary['cancellations']);
        $this->assertSame(['name' => 'Corte', 'count' => 2], $summary['top']);

        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('weekSummary.received', 3));
    }

    public function test_the_week_summary_counts_a_booking_made_just_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-06 12:00:00', 'America/Sao_Paulo'));
        $tenant = $this->makeTenant(['timezone' => 'America/Sao_Paulo']);
        $service = $this->makeService($tenant);
        $firstDay = CarbonImmutable::now($tenant->timezone)->startOfDay()->subDays(6);

        Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'scheduled_date' => $firstDay->addDays(3)->toDateString(),
            'status' => AppointmentStatus::Confirmado,
            'created_at' => $firstDay->setTime(1, 0),
        ]);

        $this->assertSame(1, app(ReportService::class)->weekSummary($tenant)['received']);
    }
}
