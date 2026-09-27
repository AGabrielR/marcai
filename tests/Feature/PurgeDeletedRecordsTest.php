<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ReviewAuthor;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\Customer;
use App\Models\Review;
use App\Models\Service;
use App\Support\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PurgeDeletedRecordsTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function trashedService(string $name, int $daysAgo): Service
    {
        $service = $this->makeService($this->makeTenant(['slug' => 'c'.uniqid()]), 1, ['name' => $name]);
        $service->delete();
        $service->forceFill(['deleted_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $service;
    }

    public function test_it_eliminates_what_passed_the_grace_period(): void
    {
        $old = $this->trashedService('Antigo', 120);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseMissing('services', ['id' => $old->id]);
    }

    public function test_it_keeps_what_is_still_inside_the_grace_period(): void
    {
        $recent = $this->trashedService('Recente', 10);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseHas('services', ['id' => $recent->id]);
    }

    public function test_it_never_touches_a_live_record(): void
    {
        $tenant = $this->makeTenant();
        $live = $this->makeService($tenant, 1, ['name' => 'Ativo']);
        $this->trashedService('Antigo', 200);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseHas('services', ['id' => $live->id, 'deleted_at' => null]);
    }

    public function test_simulating_deletes_nothing(): void
    {
        $old = $this->trashedService('Antigo', 200);

        $this->artisan('marcai:purgar', ['--simular' => true])->assertSuccessful();

        $this->assertDatabaseHas('services', ['id' => $old->id]);
    }

    public function test_the_grace_period_is_configurable(): void
    {
        $service = $this->trashedService('Trinta dias', 30);

        $this->artisan('marcai:purgar', ['--dias' => 200])->assertSuccessful();
        $this->assertDatabaseHas('services', ['id' => $service->id]);

        $this->artisan('marcai:purgar', ['--dias' => 15])->assertSuccessful();
        $this->assertDatabaseMissing('services', ['id' => $service->id]);
    }

    protected function customerWithHistory(int $removedDaysAgo): array
    {
        $tenant = $this->makeTenant(['slug' => 'c'.uniqid()]);
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->id,
            'phone' => '67999990001',
            'name' => 'Juliana Alves',
            'email' => 'ju@exemplo.com',
        ]);

        $series = AppointmentSeries::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'service_id' => $this->makeService($tenant)->id,
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(67) 99999-0001',
            'customer_email' => 'ju@exemplo.com',
            'frequency' => 1,
            'occurrences' => 4,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-22',
            'start_time' => '10:00:00',
            'notes' => 'toda quinta',
        ]);

        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'series_id' => $series->id,
            'service_id' => $this->makeService($tenant)->id,
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(67) 99999-0001',
            'customer_email' => 'ju@exemplo.com',
            'delivery_address' => 'Rua das Flores, 10',
            'notes' => 'alergia a esmalte',
            'status' => AppointmentStatus::Concluido,
            'price' => 80,
        ]);

        $review = Review::create([
            'tenant_id' => $tenant->id,
            'appointment_id' => $appointment->id,
            'author' => ReviewAuthor::Cliente,
            'author_name' => 'Juliana Alves',
            'score' => 10,
        ]);

        $customer->delete();
        $customer->forceFill(['deleted_at' => now()->subDays($removedDaysAgo)])->saveQuietly();

        return [$tenant, $customer, $appointment, $series, $review];
    }

    public function test_a_removed_customer_is_eliminated_and_the_history_anonymized(): void
    {
        [, $customer, $appointment, $series, $review] = $this->customerWithHistory(120);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);

        $appointment = Appointment::withoutGlobalScopes()->findOrFail($appointment->id);
        $this->assertSame(Customer::REMOVED_NAME, $appointment->customer_name);
        $this->assertSame(Customer::REMOVED_PHONE, $appointment->customer_phone);
        $this->assertNull($appointment->customer_email);
        $this->assertNull($appointment->delivery_address);
        $this->assertNull($appointment->notes);
        $this->assertNull($appointment->customer_id);
        $this->assertSame('80.00', $appointment->price);
        $this->assertSame(AppointmentStatus::Concluido, $appointment->status);

        $series = AppointmentSeries::withoutGlobalScopes()->findOrFail($series->id);
        $this->assertSame(Customer::REMOVED_NAME, $series->customer_name);
        $this->assertSame(Customer::REMOVED_PHONE, $series->customer_phone);
        $this->assertNull($series->customer_email);
        $this->assertNull($series->notes);

        $this->assertNull($review->fresh()->author_name);
        $this->assertSame(10, (int) $review->fresh()->score);
    }

    public function test_the_anonymized_phone_survives_the_mutator_and_builds_no_whatsapp_link(): void
    {
        [, , $appointment] = $this->customerWithHistory(120);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $appointment = Appointment::withoutGlobalScopes()->findOrFail($appointment->id);
        $appointment->update(['customer_phone' => Customer::REMOVED_PHONE]);

        $this->assertSame(Customer::REMOVED_PHONE, $appointment->fresh()->customer_phone);
        $this->assertNull(WhatsAppMessage::linkFor($appointment->fresh()));
    }

    public function test_a_customer_inside_the_grace_period_keeps_everything(): void
    {
        [, $customer, $appointment] = $this->customerWithHistory(10);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
        $this->assertSame('Juliana Alves', Appointment::withoutGlobalScopes()->find($appointment->id)->customer_name);
    }

    public function test_simulating_does_not_anonymize(): void
    {
        [, $customer, $appointment] = $this->customerWithHistory(120);

        $this->artisan('marcai:purgar', ['--simular' => true])->assertSuccessful();

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
        $this->assertSame('Juliana Alves', Appointment::withoutGlobalScopes()->find($appointment->id)->customer_name);
    }

    public function test_other_customers_history_is_untouched(): void
    {
        [$tenant] = $this->customerWithHistory(120);
        $kept = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '11988112233', 'name' => 'Marina']);
        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $kept->id,
            'service_id' => $this->makeService($tenant)->id,
            'customer_name' => 'Marina',
            'customer_phone' => '(11) 98811-2233',
        ]);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertSame('Marina', $appointment->fresh()->customer_name);
        $this->assertSame($kept->id, $appointment->fresh()->customer_id);
    }
}
