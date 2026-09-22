<?php

namespace Tests\Feature;

use App\Events\AppointmentCreated;
use App\Listeners\SendAppointmentPush;
use App\Models\PushSubscription;
use App\Services\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TenantTestCase;

class WebPushTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function payload(): array
    {
        return [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc-123',
            'keys' => [
                'p256dh' => 'BExemploDeChavePublicaDoNavegador',
                'auth' => 'authExemplo',
            ],
        ];
    }

    public function test_owner_can_subscribe_the_browser(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->postJson($this->tenantUrl($tenant, '/painel/push/inscrever'), $this->payload())
            ->assertOk();

        $this->assertDatabaseHas('push_subscriptions', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc-123',
        ]);
    }

    public function test_subscribing_twice_keeps_a_single_row(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        foreach (range(1, 2) as $ignored) {
            $this->actingAs($owner)
                ->postJson($this->tenantUrl($tenant, '/painel/push/inscrever'), $this->payload())
                ->assertOk();
        }

        $this->assertSame(1, PushSubscription::count());
    }

    public function test_guest_cannot_subscribe(): void
    {
        $tenant = $this->makeTenant();

        $this->postJson($this->tenantUrl($tenant, '/painel/push/inscrever'), $this->payload())
            ->assertUnauthorized();
    }

    public function test_subscription_can_be_removed(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->postJson($this->tenantUrl($tenant, '/painel/push/inscrever'), $this->payload())
            ->assertOk();

        $this->actingAs($owner)
            ->deleteJson($this->tenantUrl($tenant, '/painel/push/cancelar'), [
                'endpoint' => $this->payload()['endpoint'],
            ])
            ->assertOk();

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_nothing_is_sent_while_the_keys_are_missing(): void
    {
        config(['webpush.enabled' => false]);

        $service = app(WebPushService::class);

        $this->assertFalse($service->enabled());
        $this->assertSame(0, $service->send(new Collection([new PushSubscription]), ['title' => 'oi']));
    }

    public function test_listener_skips_a_tenant_without_subscriptions(): void
    {
        config(['webpush.enabled' => true]);

        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $appointment = \App\Models\Appointment::create([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'code' => 'ABC12345',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(67) 99999-0001',
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'slots' => 1,
            'price' => 45,
            'status' => \App\Enums\AppointmentStatus::Pendente,
        ]);

        $appointment->load(['service', 'tenant', 'items']);

        app(SendAppointmentPush::class)->handle(new AppointmentCreated($appointment));

        $this->assertSame(0, PushSubscription::count());
    }
}
