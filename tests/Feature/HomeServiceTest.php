<?php

namespace Tests\Feature;

use App\Enums\ServicePlace;
use App\Models\Appointment;
use App\Models\ServiceArea;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Support\TenantContext;
use App\Support\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class HomeServiceTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function homeTenant(): Tenant
    {
        return $this->makeTenant(['home_service_enabled' => true]);
    }

    protected function area(Tenant $tenant, string $name = 'Centro', int $minutes = 20, ?float $fee = null): ServiceArea
    {
        return ServiceArea::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'travel_minutes' => $minutes,
            'fee' => $fee,
            'active' => true,
        ]);
    }

    protected function book(Tenant $tenant, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->post($this->tenantUrl($tenant, '/agendar'), array_merge([
            'customer_name' => 'Carolina Mendes',
            'customer_phone' => '(67) 99812-4455',
        ], $data));
    }

    public function test_the_travel_time_is_reserved_before_the_visit_and_needs_room_in_the_day(): void
    {
        $tenant = $this->homeTenant();
        $service = $this->makeService($tenant, 2, ['place' => ServicePlace::Escolha]);
        $area = $this->area($tenant, 'Centro', 20, 10);
        $date = $this->nextWeekday(3);

        $slots = collect(app(AvailabilityService::class)->slotsForService($tenant, $date, $service, null, null, 1))->keyBy('time');
        $this->assertFalse($slots['09:00']['available']);
        $this->assertSame('Sem tempo para o deslocamento', $slots['09:00']['reason']);
        $this->assertTrue($slots['09:30']['available']);

        $this->book($tenant, [
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => '14:00',
            'at_home' => true,
            'service_area_id' => $area->id,
            'address' => 'R. Pedro Celestino, 850, ap 42',
            'address_reference' => 'portão azul',
        ])->assertRedirect();

        $appointment = Appointment::withoutGlobalScope('tenant')->firstOrFail();
        $this->assertSame($area->id, $appointment->service_area_id);
        $this->assertSame(1, $appointment->travel_slots);
        $this->assertSame('R. Pedro Celestino, 850, ap 42 · Referência: portão azul', $appointment->delivery_address);
        $this->assertEquals(10, $appointment->delivery_fee);
        $this->assertSame(round((float) $service->price + 10, 2), round((float) $appointment->price, 2));

        $slots = collect(app(AvailabilityService::class)->slotsForService($tenant, $date, $service))->keyBy('time');
        $this->assertFalse($slots['13:00']['available']);
        $this->assertTrue($slots['12:30']['available']);
        $this->assertFalse($slots['13:30']['available']);

        $message = WhatsAppMessage::forAppointment($appointment->fresh(['tenant', 'service']));
        $this->assertStringContainsString('na sua casa (R. Pedro Celestino, 850, ap 42)', $message);
        $this->assertStringNotContainsString('portão azul', $message);
    }

    public function test_a_home_only_service_needs_an_area_and_an_address_from_this_business(): void
    {
        $tenant = $this->homeTenant();
        $service = $this->makeService($tenant, 1, ['place' => ServicePlace::Domicilio]);
        $this->area($tenant);
        $date = $this->nextWeekday(3);

        app(TenantContext::class)->set(null);
        $other = $this->makeTenant(['slug' => 'outro', 'home_service_enabled' => true]);
        $foreign = $this->area($other, 'Longe');
        app(TenantContext::class)->set(null);

        $this->book($tenant, ['service_id' => $service->id, 'scheduled_date' => $date, 'start_time' => '10:00'])
            ->assertSessionHasErrors('service_area_id');
        $this->book($tenant, ['service_id' => $service->id, 'scheduled_date' => $date, 'start_time' => '10:00', 'service_area_id' => $foreign->id, 'address' => 'Rua X, 1'])
            ->assertSessionHasErrors('service_area_id');

        $own = ServiceArea::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->first();
        $this->book($tenant, ['service_id' => $service->id, 'scheduled_date' => $date, 'start_time' => '10:00', 'service_area_id' => $own->id])
            ->assertSessionHasErrors('address');

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_a_place_service_ignores_the_home_fields_and_disabled_home_service_changes_nothing(): void
    {
        $tenant = $this->homeTenant();
        $place = $this->makeService($tenant, 1);
        $area = $this->area($tenant, 'Centro', 20, 15);

        $this->book($tenant, ['service_id' => $place->id, 'scheduled_date' => $this->nextWeekday(3), 'start_time' => '10:00', 'at_home' => true, 'service_area_id' => $area->id, 'address' => 'Rua X, 1'])
            ->assertRedirect();

        $appointment = Appointment::withoutGlobalScope('tenant')->firstOrFail();
        $this->assertNull($appointment->service_area_id);
        $this->assertNull($appointment->delivery_address);
        $this->assertEquals((float) $place->price, (float) $appointment->price);

        $tenant->update(['home_service_enabled' => false]);
        $home = $this->makeService($tenant, 1, ['place' => ServicePlace::Domicilio]);

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('homeService', null)->where('services.1.place', 1));

        $this->book($tenant, ['service_id' => $home->id, 'scheduled_date' => $this->nextWeekday(3), 'start_time' => '11:00'])->assertRedirect();
        $this->assertNull(Appointment::withoutGlobalScope('tenant')->latest('id')->first()->service_area_id);
    }

    public function test_the_public_page_lists_the_areas_and_the_availability_counts_the_travel(): void
    {
        $tenant = $this->homeTenant();
        $service = $this->makeService($tenant, 1, ['place' => ServicePlace::Escolha]);
        $area = $this->area($tenant, 'Coophavila', 45, 15);
        $date = $this->nextWeekday(3);

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('services.0.place', ServicePlace::Escolha->value)
                ->where('homeService.areas.0.name', 'Coophavila')
                ->where('homeService.areas.0.fee', 15)
                ->missing('homeService.areas.0.travel_minutes'));

        $slots = collect($this->getJson($this->tenantUrl($tenant, "/disponibilidade?service={$service->id}&date={$date}&area={$area->id}"))->json('slots'))->keyBy('time');
        $this->assertFalse($slots['09:30']['available']);
        $this->assertTrue($slots['10:00']['available']);

        $plain = collect($this->getJson($this->tenantUrl($tenant, "/disponibilidade?service={$service->id}&date={$date}"))->json('slots'))->keyBy('time');
        $this->assertTrue($plain['09:00']['available']);
    }

    public function test_only_the_owner_manages_the_areas_of_the_own_business(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->put($this->tenantUrl($tenant, '/painel/configuracoes/domicilio'), ['enabled' => true])->assertRedirect();
        $this->assertTrue($tenant->fresh()->home_service_enabled);

        $this->post($this->tenantUrl($tenant, '/painel/configuracoes/domicilio/regioes'), ['name' => 'Centro', 'travel_minutes' => 20, 'fee' => 0])->assertSessionHasNoErrors();
        $this->post($this->tenantUrl($tenant, '/painel/configuracoes/domicilio/regioes'), ['name' => 'Centro', 'travel_minutes' => 30])->assertSessionHasErrors('name');

        $area = ServiceArea::withoutGlobalScope('tenant')->firstOrFail();
        $this->assertNull($area->fee);

        $this->put($this->tenantUrl($tenant, "/painel/configuracoes/domicilio/regioes/{$area->id}"), ['name' => 'Centro', 'travel_minutes' => 25, 'fee' => 8])->assertSessionHasNoErrors();
        $this->assertSame(25, $area->fresh()->travel_minutes);

        $this->get($this->tenantUrl($tenant, '/painel/configuracoes?aba=home'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('homeService.enabled', true)->where('homeService.areas.0.reserved_minutes', 30));

        $staff = User::factory()->staffOf($tenant)->create();
        $this->actingAs($staff)->post($this->tenantUrl($tenant, '/painel/configuracoes/domicilio/regioes'), ['name' => 'Norte', 'travel_minutes' => 30])->assertForbidden();

        app(TenantContext::class)->set(null);
        $other = $this->makeTenant(['slug' => 'outro']);
        $otherOwner = $this->makeOwner($other);
        $this->actingAs($otherOwner)->delete($this->tenantUrl($other, "/painel/configuracoes/domicilio/regioes/{$area->id}"))->assertNotFound();
        $this->assertNotNull($area->fresh());
    }

    protected function panelBooking(Tenant $tenant, array $data): \Illuminate\Testing\TestResponse
    {
        $owner = User::where('tenant_id', $tenant->id)->first() ?? $this->makeOwner($tenant);

        return $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/agendamentos'), array_merge([
            'customer_name' => 'Ana Paula',
            'customer_phone' => '(67) 99812-0001',
            'frequency' => 1,
            'occurrences' => 1,
        ], $data));
    }

    public function test_the_owner_books_a_home_visit_from_the_panel_with_recurrence(): void
    {
        $tenant = $this->homeTenant();
        $service = $this->makeService($tenant, 2, ['place' => ServicePlace::Escolha]);
        $area = $this->area($tenant, 'Jardim dos Estados', 25, 8);

        $this->panelBooking($tenant, ['service_id' => $service->id, 'scheduled_date' => $this->nextWeekday(4), 'start_time' => '10:00', 'at_home' => true, 'service_area_id' => $area->id])
            ->assertSessionHasErrors('address');

        $this->panelBooking($tenant, [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(4),
            'start_time' => '10:00',
            'occurrences' => 2,
            'at_home' => true,
            'service_area_id' => $area->id,
            'address' => 'R. Ceará, 312',
        ])->assertRedirect();

        $appointments = Appointment::withoutGlobalScope('tenant')->orderBy('scheduled_date')->get();
        $this->assertCount(2, $appointments);
        $this->assertTrue($appointments->every(fn (Appointment $item) => $item->service_area_id === $area->id && $item->travel_slots === 1 && $item->delivery_address === 'R. Ceará, 312'));
        $this->assertSame(round((float) $service->price + 8, 2), round((float) $appointments->first()->price, 2));

        $slots = collect($this->getJson($this->tenantUrl($tenant, "/painel/agendamentos/disponibilidade?service={$service->id}&date={$this->nextWeekday(4)}&area={$area->id}"))->json('slots'))->keyBy('time');
        $this->assertFalse($slots['09:00']['available']);
        $this->assertFalse($slots['11:00']['available']);
        $this->assertTrue($slots['11:30']['available']);
    }

    public function test_a_home_visit_can_move_a_little_on_the_same_day_but_keeps_its_travel(): void
    {
        $tenant = $this->homeTenant();
        $owner = $this->makeOwner($tenant);
        $service = $this->makeService($tenant, 2, ['place' => ServicePlace::Domicilio]);
        $area = $this->area($tenant, 'Centro', 30);
        $date = $this->nextWeekday(3);

        $this->book($tenant, ['service_id' => $service->id, 'scheduled_date' => $date, 'start_time' => '10:00', 'service_area_id' => $area->id, 'address' => 'Rua X, 1'])->assertRedirect();
        $appointment = Appointment::withoutGlobalScope('tenant')->firstOrFail();

        $url = $this->tenantUrl($tenant, "/painel/agendamentos/{$appointment->id}/reagendar");
        $this->actingAs($owner)->patch($url, ['scheduled_date' => $date, 'start_time' => '09:00'])->assertSessionHasErrors('start_time');
        $this->patch($url, ['scheduled_date' => $date, 'start_time' => '10:30'])->assertSessionHasNoErrors();

        $appointment->refresh();
        $this->assertSame('10:30:00', $appointment->start_time);
        $this->assertSame(1, $appointment->travel_slots);

        $rows = collect($this->get($this->tenantUrl($tenant, '/painel/dashboard?date='.$date))->viewData('page')['props']['agenda']['rows'])->keyBy('time');
        $this->assertSame('Centro', $rows['10:00']['travel']['area']);
        $this->assertSame('10:30', $rows['10:00']['travel']['starts_at']);
        $this->assertNull($rows['09:30']['travel']);
    }
}
