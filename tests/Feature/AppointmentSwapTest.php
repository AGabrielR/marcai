<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class AppointmentSwapTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $owner;

    protected string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->makeTenant();
        $this->owner = $this->makeOwner($this->tenant);
        $this->date = $this->nextWeekday();
    }

    protected function appointment(string $time, ?Service $service = null, array $extra = []): Appointment
    {
        $service ??= $this->makeService($this->tenant, 1, ['name' => 'Corte '.$time]);
        $end = $this->tenant->slot_interval_minutes * $service->slots;

        return Appointment::factory()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'service_id' => $service->id,
            'scheduled_date' => $this->date,
            'start_time' => $time.':00',
            'end_time' => date('H:i:s', strtotime($time) + $end * 60),
            'slots' => $service->slots,
            'customer_name' => 'Cliente '.$time,
            'status' => AppointmentStatus::Confirmado,
        ], $extra));
    }

    protected function doSwap(Appointment $appointment, Appointment $with, bool $keep = false, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->owner)->patchJson(
            $this->tenantUrl($this->tenant, "/painel/agendamentos/{$appointment->id}/trocar"),
            ['with' => $with->id, 'keep_status' => $keep]
        );
    }

    protected function slotOf(Appointment $appointment): string
    {
        $appointment->refresh();

        return $appointment->scheduled_date->toDateString().' '.substr($appointment->start_time, 0, 5).'-'.substr($appointment->end_time, 0, 5);
    }

    public function test_two_appointments_of_the_same_day_trade_places(): void
    {
        $a = $this->appointment('15:00');
        $b = $this->appointment('15:30');

        $this->doSwap($a, $b, keep: true)->assertOk()
            ->assertJsonPath('appointments.0.id', $a->id)
            ->assertJsonPath('appointments.0.customer_name', 'Cliente 15:00');

        $this->assertSame("{$this->date} 15:30-16:00", $this->slotOf($a));
        $this->assertSame("{$this->date} 15:00-15:30", $this->slotOf($b));
        $this->assertSame(AppointmentStatus::Confirmado, $a->status);
    }

    public function test_the_whatsapp_links_carry_the_new_times(): void
    {
        $a = $this->appointment('15:00', null, ['customer_phone' => '(11) 99999-0001']);
        $b = $this->appointment('15:30', null, ['customer_phone' => '(11) 99999-0002']);

        $links = $this->doSwap($a, $b)->assertOk()->json('appointments.*.whatsapp_url');

        $this->assertStringContainsString('wa.me/5511999990001', $links[0]);
        $this->assertStringContainsString(rawurlencode('15:30'), $links[0]);
        $this->assertStringContainsString(rawurlencode('15:00'), $links[1]);
    }

    public function test_the_checkbox_decides_whether_the_status_is_kept_or_goes_back_to_pending(): void
    {
        $a = $this->appointment('10:00');
        $b = $this->appointment('11:00');

        $this->doSwap($a, $b, keep: true)->assertOk();
        $this->assertSame(AppointmentStatus::Confirmado, $a->refresh()->status);
        $this->assertSame(AppointmentStatus::Confirmado, $b->refresh()->status);

        $this->doSwap($a, $b, keep: false)->assertOk();
        $this->assertSame(AppointmentStatus::Pendente, $a->refresh()->status);
        $this->assertSame(AppointmentStatus::Pendente, $b->refresh()->status);
    }

    public function test_it_swaps_between_different_days(): void
    {
        $a = $this->appointment('10:00');
        $otherDay = \Carbon\CarbonImmutable::parse($this->date)->addDays(2)->toDateString();
        $b = $this->appointment('14:00', null, ['scheduled_date' => $otherDay]);

        $this->doSwap($a, $b)->assertOk();

        $this->assertSame("{$otherDay} 14:00-14:30", $this->slotOf($a));
        $this->assertSame("{$this->date} 10:00-10:30", $this->slotOf($b));
    }

    public function test_services_with_different_durations_swap_when_they_fit(): void
    {
        $long = $this->makeService($this->tenant, 2, ['name' => 'Coloração']);
        $a = $this->appointment('15:00', $long);
        $b = $this->appointment('16:00');

        $this->doSwap($a, $b)->assertOk();

        $this->assertSame("{$this->date} 16:00-17:00", $this->slotOf($a));
        $this->assertSame("{$this->date} 15:00-15:30", $this->slotOf($b));
    }

    public function test_nothing_changes_when_one_of_them_does_not_fit_in_the_new_place(): void
    {
        $long = $this->makeService($this->tenant, 2, ['name' => 'Coloração']);
        $a = $this->appointment('15:00', $long);
        $b = $this->appointment('16:30');
        $this->appointment('17:00');

        $this->doSwap($a, $b)->assertStatus(422)->assertJsonValidationErrors('with');

        $this->assertSame("{$this->date} 15:00-16:00", $this->slotOf($a));
        $this->assertSame("{$this->date} 16:30-17:00", $this->slotOf($b));
        $this->assertSame(AppointmentStatus::Confirmado, $a->status);
    }

    public function test_a_swap_that_would_make_the_two_overlap_is_refused(): void
    {
        $short = $this->makeService($this->tenant, 1, ['name' => 'Barba']);
        $long = $this->makeService($this->tenant, 2, ['name' => 'Coloração']);
        $a = $this->appointment('15:00', $short);
        $b = $this->appointment('15:30', $long);

        $this->doSwap($a, $b)->assertStatus(422)->assertJsonValidationErrors('with');

        $this->assertSame("{$this->date} 15:00-15:30", $this->slotOf($a));
        $this->assertSame("{$this->date} 15:30-16:30", $this->slotOf($b));
    }

    public function test_a_closed_day_refuses_the_swap_and_changes_nothing(): void
    {
        $a = $this->appointment('10:00');
        $closedDay = \Carbon\CarbonImmutable::parse($this->date)->addDays(1)->toDateString();
        $b = $this->appointment('14:00', null, ['scheduled_date' => $closedDay]);
        ScheduleBlock::create(['tenant_id' => $this->tenant->id, 'reason' => 'Feriado', 'starts_on' => $this->date, 'ends_on' => $this->date]);

        $this->doSwap($a, $b)->assertStatus(422)->assertJsonValidationErrors('with');

        $this->assertSame("{$this->date} 10:00-10:30", $this->slotOf($a));
        $this->assertSame("{$closedDay} 14:00-14:30", $this->slotOf($b));
    }

    public function test_the_swap_works_close_to_the_hour_despite_the_minimum_notice(): void
    {
        $this->tenant->update(['min_notice_minutes' => 120]);
        $today = now($this->tenant->timezone)->toDateString();
        $a = $this->appointment('09:00', null, ['scheduled_date' => $today]);
        $b = $this->appointment('09:30', null, ['scheduled_date' => $today]);

        $this->doSwap($a, $b)->assertOk();

        $this->assertSame("{$today} 09:30-10:00", $this->slotOf($a));
    }

    public function test_a_past_day_is_refused(): void
    {
        $a = $this->appointment('10:00');
        $b = $this->appointment('10:00', null, ['scheduled_date' => now($this->tenant->timezone)->subDay()->toDateString()]);

        $this->doSwap($a, $b)->assertStatus(422)->assertJsonValidationErrors('with');
    }

    public function test_a_class_cannot_be_swapped(): void
    {
        $class = $this->makeService($this->tenant, 1, ['name' => 'Funcional', 'capacity' => 5]);
        $a = $this->appointment('10:00');
        $b = $this->appointment('11:00', $class);

        $this->doSwap($a, $b)->assertStatus(422)->assertJsonValidationErrors('with');
        $this->assertSame("{$this->date} 10:00-10:30", $this->slotOf($a));
    }

    public function test_cancelled_or_concluded_appointments_cannot_be_swapped(): void
    {
        $a = $this->appointment('10:00');
        $b = $this->appointment('11:00', null, ['status' => AppointmentStatus::Cancelado]);

        $this->doSwap($a, $b)->assertStatus(422)->assertJsonValidationErrors('with');
    }

    public function test_each_keeps_its_own_professional_and_both_agendas_are_checked(): void
    {
        $this->tenant->update(['professionals_enabled' => true]);
        $ana = Professional::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana']);
        $bia = Professional::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Bia']);
        $a = $this->appointment('10:00', null, ['professional_id' => $ana->id]);
        $b = $this->appointment('11:00', null, ['professional_id' => $bia->id]);

        $this->doSwap($a, $b)->assertOk();

        $this->assertSame("{$this->date} 11:00-11:30", $this->slotOf($a));
        $this->assertSame($ana->id, $a->professional_id);
        $this->assertSame($bia->id, $b->refresh()->professional_id);
    }

    public function test_staff_tied_to_a_professional_cannot_swap_with_another_professionals_appointment(): void
    {
        $this->tenant->update(['professionals_enabled' => true]);
        $ana = Professional::factory()->create(['tenant_id' => $this->tenant->id]);
        $bia = Professional::factory()->create(['tenant_id' => $this->tenant->id]);
        $staff = User::factory()->staffOf($this->tenant, $ana)->create();
        $mine = $this->appointment('10:00', null, ['professional_id' => $ana->id]);
        $theirs = $this->appointment('11:00', null, ['professional_id' => $bia->id]);

        $this->doSwap($mine, $theirs, user: $staff)->assertForbidden();
        $this->doSwap($theirs, $mine, user: $staff)->assertForbidden();
        $this->assertSame("{$this->date} 10:00-10:30", $this->slotOf($mine));

        $candidates = $this->actingAs($staff)->getJson($this->tenantUrl($this->tenant, "/painel/agendamentos/{$mine->id}/troca?date={$this->date}"))->assertOk();
        $this->assertSame([], $candidates->json('appointments'));
    }

    public function test_an_appointment_of_another_business_is_not_found(): void
    {
        $other = Tenant::factory()->create(['slug' => 'outro']);
        $foreign = Appointment::factory()->create(['tenant_id' => $other->id, 'service_id' => Service::factory()->create(['tenant_id' => $other->id])->id, 'scheduled_date' => $this->date]);
        $mine = $this->appointment('10:00');

        $this->doSwap($mine, $foreign)->assertNotFound();
    }

    public function test_the_candidates_come_closest_first_on_the_same_day_and_by_time_on_other_days(): void
    {
        $a = $this->appointment('15:00');
        $this->appointment('09:00');
        $this->appointment('15:30');
        $this->appointment('13:00');
        $this->appointment('16:00', null, ['status' => AppointmentStatus::Cancelado]);

        $times = collect($this->actingAs($this->owner)->getJson($this->tenantUrl($this->tenant, "/painel/agendamentos/{$a->id}/troca?date={$this->date}"))->assertOk()->json('appointments'))->pluck('start_time')->all();
        $this->assertSame(['15:30', '13:00', '09:00'], $times);

        $otherDay = \Carbon\CarbonImmutable::parse($this->date)->addDay()->toDateString();
        $this->appointment('14:00', null, ['scheduled_date' => $otherDay]);
        $this->appointment('10:00', null, ['scheduled_date' => $otherDay]);

        $times = collect($this->actingAs($this->owner)->getJson($this->tenantUrl($this->tenant, "/painel/agendamentos/{$a->id}/troca?date={$otherDay}"))->json('appointments'))->pluck('start_time')->all();
        $this->assertSame(['10:00', '14:00'], $times);
    }
}
