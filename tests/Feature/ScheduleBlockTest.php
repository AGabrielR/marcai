<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Services\AvailabilityService;
use App\Services\ScheduleBlockService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ScheduleBlockTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function bookAt($tenant, $service, string $date, string $time, array $extra = []): Appointment
    {
        return Appointment::create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'code' => strtoupper(substr(md5($date.$time.random_int(1, 9999)), 0, 8)),
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(67) 99999-0001',
            'scheduled_date' => $date,
            'start_time' => $time.':00',
            'end_time' => substr($time, 0, 2).':30:00',
            'slots' => 1,
            'price' => 45,
            'status' => AppointmentStatus::Pendente,
        ], $extra));
    }

    public function test_a_closed_day_removes_every_slot(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'reason' => 'Férias',
            'starts_on' => $date,
            'ends_on' => $date,
        ]);

        $slots = app(AvailabilityService::class)->slotsForService($tenant, $date, $service);

        $this->assertNotEmpty($slots);
        $this->assertEmpty(array_filter($slots, fn ($slot) => $slot['available']));
        $this->assertSame('Férias', $slots[0]['reason']);
    }

    public function test_closing_early_only_removes_the_end_of_the_day(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'reason' => 'Saída antecipada',
            'starts_on' => $date,
            'ends_on' => $date,
            'starts_at' => '15:00:00',
            'ends_at' => '23:59:00',
        ]);

        $slots = collect(app(AvailabilityService::class)->slotsForService($tenant, $date, $service))
            ->keyBy('time');

        $this->assertTrue($slots['09:00']['available']);
        $this->assertTrue($slots['14:30']['available']);
        $this->assertFalse($slots['15:00']['available']);
        $this->assertSame('Saída antecipada', $slots['15:00']['reason']);
    }

    public function test_a_block_for_one_professional_does_not_close_the_others(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $service = $this->makeService($tenant);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos']);
        $rodrigo = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rodrigo']);
        $date = $this->nextWeekday();

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'professional_id' => $marcos->id,
            'reason' => 'Consulta médica',
            'starts_on' => $date,
            'ends_on' => $date,
        ]);

        $availability = app(AvailabilityService::class);

        $blocked = collect($availability->slotsForService($tenant, $date, $service, null, $marcos));
        $free = collect($availability->slotsForService($tenant, $date, $service, null, $rodrigo));

        $this->assertEmpty($blocked->where('available', true));
        $this->assertNotEmpty($free->where('available', true));
    }

    public function test_a_block_for_one_unit_does_not_close_the_other(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $service = $this->makeService($tenant);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id]);
        $pinheiros = Location::factory()->create(['tenant_id' => $tenant->id]);
        $date = $this->nextWeekday();

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'location_id' => $centro->id,
            'starts_on' => $date,
            'ends_on' => $date,
        ]);

        $availability = app(AvailabilityService::class);

        $this->assertEmpty(collect($availability->slotsForService($tenant, $date, $service, $centro))->where('available', true));
        $this->assertNotEmpty(collect($availability->slotsForService($tenant, $date, $service, $pinheiros))->where('available', true));
    }

    public function test_the_public_page_cannot_book_inside_a_closed_day(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'reason' => 'Feriado',
            'starts_on' => $date,
            'ends_on' => $date,
        ]);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(67) 99999-0001',
        ])->assertSessionHasErrors('start_time');

        $this->assertSame(0, Appointment::count());
    }

    public function test_conflicts_list_the_appointments_stuck_in_the_period(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();
        $other = $this->nextWeekday(3);

        $stuck = $this->bookAt($tenant, $service, $date, '10:00');
        $this->bookAt($tenant, $service, $other, '10:00');
        $this->bookAt($tenant, $service, $date, '11:00', ['status' => AppointmentStatus::Cancelado]);

        app(TenantContext::class)->set($tenant);

        $conflicts = app(ScheduleBlockService::class)->conflicts($tenant, [
            'starts_on' => $date,
            'ends_on' => $date,
            'all_day' => true,
            'location_id' => null,
            'professional_id' => null,
            'reason' => null,
        ]);

        $this->assertCount(1, $conflicts);
        $this->assertSame($stuck->id, $conflicts->first()->id);
    }

    public function test_early_closing_only_conflicts_with_the_late_appointments(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        $this->bookAt($tenant, $service, $date, '09:00');
        $late = $this->bookAt($tenant, $service, $date, '16:00');

        app(TenantContext::class)->set($tenant);

        $conflicts = app(ScheduleBlockService::class)->conflicts($tenant, [
            'starts_on' => $date,
            'ends_on' => $date,
            'all_day' => false,
            'starts_at' => '15:00',
            'ends_at' => '23:59',
            'location_id' => null,
            'professional_id' => null,
            'reason' => null,
        ]);

        $this->assertCount(1, $conflicts);
        $this->assertSame($late->id, $conflicts->first()->id);
    }

    public function test_owner_creates_a_block_and_lands_on_the_conflict_screen(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        $this->bookAt($tenant, $service, $date, '10:00');

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/bloqueios'), [
                'reason' => 'Férias',
                'starts_on' => $date,
                'ends_on' => $date,
                'all_day' => true,
            ])
            ->assertRedirect();

        $block = ScheduleBlock::firstOrFail();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/bloqueios/'.$block->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/ScheduleBlocks/Show')
                ->has('conflicts', 1)
                ->where('conflicts.0.customer_name', 'Marina Alves'));
    }

    public function test_an_appointment_can_be_moved_out_of_the_closed_period(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $closed = $this->nextWeekday();
        $open = $this->nextWeekday(2);

        $appointment = $this->bookAt($tenant, $service, $closed, '10:00');

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'reason' => 'Férias',
            'starts_on' => $closed,
            'ends_on' => $closed,
        ]);

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, '/painel/agendamentos/'.$appointment->id.'/reagendar'), [
                'scheduled_date' => $open,
                'start_time' => '11:00',
            ])
            ->assertRedirect();

        $appointment->refresh();

        $this->assertSame($open, $appointment->scheduled_date->toDateString());
        $this->assertSame('11:00:00', $appointment->start_time);
    }

    public function test_rescheduling_into_the_closed_period_is_refused(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $closed = $this->nextWeekday();
        $open = $this->nextWeekday(2);

        $appointment = $this->bookAt($tenant, $service, $open, '10:00');

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'reason' => 'Férias',
            'starts_on' => $closed,
            'ends_on' => $closed,
        ]);

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, '/painel/agendamentos/'.$appointment->id.'/reagendar'), [
                'scheduled_date' => $closed,
                'start_time' => '10:00',
            ])
            ->assertSessionHasErrors('start_time');

        $this->assertSame($open, $appointment->refresh()->scheduled_date->toDateString());
    }

    public function test_rescheduling_onto_a_busy_slot_is_refused(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        $first = $this->bookAt($tenant, $service, $date, '10:00');
        $second = $this->bookAt($tenant, $service, $date, '11:00');

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, '/painel/agendamentos/'.$second->id.'/reagendar'), [
                'scheduled_date' => $date,
                'start_time' => '10:00',
            ])
            ->assertSessionHasErrors('start_time');

        $this->assertSame('11:00:00', $second->refresh()->start_time);
        $this->assertSame('10:00:00', $first->refresh()->start_time);
    }

    public function test_reopening_the_period_frees_the_slots_again(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        $block = ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'starts_on' => $date,
            'ends_on' => $date,
        ]);

        app(TenantContext::class)->set($tenant);
        app(AvailabilityService::class)->bumpVersion($tenant);

        $this->assertEmpty(collect(app(AvailabilityService::class)->slotsForService($tenant, $date, $service))->where('available', true));

        app(ScheduleBlockService::class)->delete($block);

        $this->assertNotEmpty(collect(app(AvailabilityService::class)->slotsForService($tenant, $date, $service))->where('available', true));
    }

    public function test_blocks_never_leak_between_tenants(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $service = $this->makeService($other);
        $date = $this->nextWeekday();

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'starts_on' => $date,
            'ends_on' => $date,
        ]);

        $this->assertNotEmpty(
            collect(app(AvailabilityService::class)->slotsForService($other, $date, $service))->where('available', true)
        );
    }
}
