<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\PushSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class SoftDeleteTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_order_lines_survive_a_delete(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
        ]);

        $item = AppointmentItem::create([
            'appointment_id' => $appointment->id,
            'service_id' => $service->id,
            'name' => 'Cookie',
            'unit_price' => 10,
            'quantity' => 2,
            'total' => 20,
        ]);

        $item->delete();

        $this->assertSoftDeleted('appointment_items', ['id' => $item->id]);
        $this->assertNotNull(AppointmentItem::withTrashed()->find($item->id));
    }

    public function test_push_subscription_is_removed_for_good(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $subscription = PushSubscription::create([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'endpoint' => 'https://exemplo/endpoint-unico',
            'public_key' => 'chave',
            'auth_token' => 'token',
        ]);

        $subscription->delete();

        $this->assertDatabaseMissing('push_subscriptions', ['endpoint' => 'https://exemplo/endpoint-unico']);

        PushSubscription::create([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'endpoint' => 'https://exemplo/endpoint-unico',
            'public_key' => 'chave',
            'auth_token' => 'token',
        ]);

        $this->assertDatabaseCount('push_subscriptions', 1);
    }
}
