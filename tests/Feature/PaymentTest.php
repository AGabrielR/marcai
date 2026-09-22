<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Events\PaymentPending;
use App\Models\Appointment;
use App\Services\PaymentAlertService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PaymentTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function delivered($tenant, $service, array $extra = []): Appointment
    {
        return Appointment::create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'code' => strtoupper(substr(md5(random_int(1, 999999)), 0, 8)),
            'customer_name' => 'Juliana Prado',
            'customer_phone' => '(67) 99999-0001',
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'slots' => 1,
            'price' => 70,
            'status' => AppointmentStatus::Concluido,
        ], $extra));
    }

    public function test_owner_confirms_a_payment(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $appointment = $this->delivered($tenant, $service);

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, '/painel/agendamentos/'.$appointment->id.'/pagamento'), [
                'payment_method' => PaymentMethod::Pix->value,
            ])
            ->assertRedirect();

        $appointment->refresh();

        $this->assertNotNull($appointment->paid_at);
        $this->assertSame(PaymentMethod::Pix, $appointment->payment_method);
    }

    public function test_payment_can_be_undone(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $appointment = $this->delivered($tenant, $service, ['paid_at' => now(), 'payment_method' => PaymentMethod::Pix]);

        $this->actingAs($this->makeOwner($tenant))
            ->delete($this->tenantUrl($tenant, '/painel/agendamentos/'.$appointment->id.'/pagamento'))
            ->assertRedirect();

        $appointment->refresh();

        $this->assertNull($appointment->paid_at);
        $this->assertNull($appointment->payment_method);
    }

    public function test_an_invalid_method_is_refused(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $appointment = $this->delivered($tenant, $service);

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, '/painel/agendamentos/'.$appointment->id.'/pagamento'), [
                'payment_method' => 99,
            ])
            ->assertSessionHasErrors('payment_method');

        $this->assertNull($appointment->refresh()->paid_at);
    }

    public function test_only_delivered_and_unpaid_orders_are_pending(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $unpaid = $this->delivered($tenant, $service);
        $this->delivered($tenant, $service, ['paid_at' => now()]);
        $this->delivered($tenant, $service, ['status' => AppointmentStatus::Pendente]);
        $this->delivered($tenant, $service, ['status' => AppointmentStatus::Cancelado]);

        $pending = app(PaymentService::class)->pending($tenant);

        $this->assertCount(1, $pending);
        $this->assertSame($unpaid->id, $pending->first()->id);
    }

    public function test_summary_adds_up_what_is_owed(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->delivered($tenant, $service, ['price' => 70]);
        $this->delivered($tenant, $service, ['price' => 45]);
        $this->delivered($tenant, $service, ['price' => 100, 'paid_at' => now()]);

        $summary = app(PaymentService::class)->summary($tenant);

        $this->assertSame(2, $summary['count']);
        $this->assertSame(115.0, $summary['total']);
    }

    public function test_the_receivables_screen_lists_the_open_orders(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $this->delivered($tenant, $service);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/cobrancas'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Payments/Index')
                ->has('pending', 1)
                ->where('pending.0.customer_name', 'Juliana Prado')
                ->where('summary.count', 1));
    }

    public function test_the_alert_only_fires_after_the_configured_delay(): void
    {
        Event::fake([PaymentPending::class]);

        $tenant = $this->makeTenant(['payment_alert_hours' => 24]);
        $service = $this->makeService($tenant);

        $this->delivered($tenant, $service);

        app(PaymentAlertService::class)->dispatchDue();

        Event::assertNotDispatched(PaymentPending::class);

        Appointment::query()->update(['updated_at' => now()->subHours(30)]);

        app(PaymentAlertService::class)->dispatchDue();

        Event::assertDispatched(PaymentPending::class, fn (PaymentPending $event) => $event->count === 1
            && $event->total === 70.0
            && $event->tenant->is($tenant));
    }

    public function test_a_tenant_that_turned_the_alert_off_is_left_alone(): void
    {
        Event::fake([PaymentPending::class]);

        $tenant = $this->makeTenant(['payment_alerts_enabled' => false, 'payment_alert_hours' => 1]);
        $service = $this->makeService($tenant);

        $this->delivered($tenant, $service);
        Appointment::query()->update(['updated_at' => now()->subHours(30)]);

        app(PaymentAlertService::class)->dispatchDue();

        Event::assertNotDispatched(PaymentPending::class);
    }

    public function test_the_alert_never_mixes_tenants(): void
    {
        Event::fake([PaymentPending::class]);

        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $service = $this->makeService($tenant);

        $this->delivered($tenant, $service);
        Appointment::query()->update(['updated_at' => now()->subHours(30)]);

        app(PaymentAlertService::class)->dispatchDue();

        Event::assertDispatched(PaymentPending::class, fn (PaymentPending $event) => $event->tenant->is($tenant));
        Event::assertDispatchedTimes(PaymentPending::class, 1);
    }

    public function test_the_charge_message_carries_the_amount(): void
    {
        $tenant = $this->makeTenant(['name' => 'Cookies da Ju']);
        $service = $this->makeService($tenant);
        $appointment = $this->delivered($tenant, $service, ['price' => 70]);
        $appointment->load('tenant');

        $message = \App\Support\WhatsAppMessage::chargeMessage($appointment);

        $this->assertStringContainsString('Cookies da Ju', $message);
        $this->assertStringContainsString('R$ 70,00', $message);
    }

    public function test_marking_as_charged_does_not_settle_the_order(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $appointment = $this->delivered($tenant, $service);

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, '/painel/agendamentos/'.$appointment->id.'/cobrado'))
            ->assertRedirect();

        $appointment->refresh();

        $this->assertNotNull($appointment->charged_at);
        $this->assertNull($appointment->paid_at);
        $this->assertCount(1, app(PaymentService::class)->pending($tenant));
    }
}
