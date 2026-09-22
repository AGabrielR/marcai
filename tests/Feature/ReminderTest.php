<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentReminder;
use App\Models\Appointment;
use App\Models\Location;
use App\Services\ReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TenantTestCase;

class ReminderTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function appointmentStartingIn(int $minutes, array $attributes = []): Appointment
    {
        $tenant = $attributes['tenant'] ?? $this->makeTenant();
        unset($attributes['tenant']);

        $service = $this->makeService($tenant);
        $start = CarbonImmutable::now($tenant->timezone)->addMinutes($minutes);

        return Appointment::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'scheduled_date' => $start->toDateString(),
            'start_time' => $start->format('H:i:00'),
            'end_time' => $start->addMinutes(30)->format('H:i:00'),
            'status' => AppointmentStatus::Confirmado,
        ], $attributes));
    }

    public function test_appointment_inside_the_lead_window_is_broadcast(): void
    {
        Event::fake([AppointmentReminder::class]);

        $appointment = $this->appointmentStartingIn(10);

        $sent = app(ReminderService::class)->dispatchDue();

        $this->assertSame(1, $sent);

        Event::assertDispatched(
            AppointmentReminder::class,
            fn (AppointmentReminder $event) => $event->appointment->is($appointment)
        );

        $this->assertNotNull($appointment->fresh()->reminded_at);
    }

    public function test_appointment_outside_the_lead_window_is_not_broadcast(): void
    {
        Event::fake([AppointmentReminder::class]);

        $appointment = $this->appointmentStartingIn(90);

        $this->assertSame(0, app(ReminderService::class)->dispatchDue());

        Event::assertNotDispatched(AppointmentReminder::class);
        $this->assertNull($appointment->fresh()->reminded_at);
    }

    public function test_reminder_is_sent_only_once(): void
    {
        Event::fake([AppointmentReminder::class]);

        $this->appointmentStartingIn(10);

        $this->assertSame(1, app(ReminderService::class)->dispatchDue());
        $this->assertSame(0, app(ReminderService::class)->dispatchDue());

        Event::assertDispatchedTimes(AppointmentReminder::class, 1);
    }

    public function test_cancelled_appointment_is_not_broadcast(): void
    {
        Event::fake([AppointmentReminder::class]);

        $this->appointmentStartingIn(10, ['status' => AppointmentStatus::Cancelado]);

        $this->assertSame(0, app(ReminderService::class)->dispatchDue());
        Event::assertNotDispatched(AppointmentReminder::class);
    }

    public function test_lead_window_follows_the_tenant_setting(): void
    {
        Event::fake([AppointmentReminder::class]);

        $tenant = $this->makeTenant(['reminder_minutes_before' => 5]);
        $this->appointmentStartingIn(10, ['tenant' => $tenant]);

        $this->assertSame(0, app(ReminderService::class)->dispatchDue());

        $tenant->update(['reminder_minutes_before' => 20]);

        $this->assertSame(1, app(ReminderService::class)->dispatchDue());
    }

    public function test_inactive_tenant_does_not_broadcast(): void
    {
        Event::fake([AppointmentReminder::class]);

        $tenant = $this->makeTenant();
        $this->appointmentStartingIn(10, ['tenant' => $tenant]);
        $tenant->update(['active' => false]);

        $this->assertSame(0, app(ReminderService::class)->dispatchDue());
        Event::assertNotDispatched(AppointmentReminder::class);
    }

    public function test_payload_carries_customer_service_and_location(): void
    {
        $tenant = $this->makeTenant();
        $location = Location::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Unidade Centro',
            'address' => 'Rua das Tesouras, 120',
        ]);

        $appointment = $this->appointmentStartingIn(10, [
            'tenant' => $tenant,
            'location_id' => $location->id,
            'customer_name' => 'Marina Alves',
        ]);

        $event = new AppointmentReminder($appointment->fresh(['service', 'location']), 10);
        $payload = $event->broadcastWith();

        $this->assertSame('Marina Alves', $payload['customer_name']);
        $this->assertSame($appointment->service->name, $payload['service']);
        $this->assertSame('Unidade Centro', $payload['location']);
        $this->assertSame('Rua das Tesouras, 120', $payload['location_address']);
        $this->assertSame(10, $payload['minutes_ahead']);
    }

    public function test_event_broadcasts_on_the_tenant_private_channel(): void
    {
        $appointment = $this->appointmentStartingIn(10);
        $channels = (new AppointmentReminder($appointment, 10))->broadcastOn();

        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame(
            'private-tenant.'.$appointment->tenant_id.'.appointments',
            $channels[0]->name
        );
    }
}
