<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ClubMembershipStatus;
use App\Events\ClubAlert;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Models\ClubMembership;
use App\Models\ClubStandingOrder;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\ClubService;
use App\Services\RecurrenceService;
use App\Services\StandingOrderService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ClubFixedSlotTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-05 06:10:00', 'America/Sao_Paulo'));
    }

    protected function standing(): StandingOrderService
    {
        return app(StandingOrderService::class);
    }

    protected function studio(int $uses = 4, bool $weekly = false, bool $package = false): array
    {
        $tenant = $this->makeTenant(['slug' => 'carla']);
        app(TenantContext::class)->set($tenant);

        $manicure = $this->makeService($tenant, 2, ['name' => 'Manicure', 'price' => 35]);
        $customer = Customer::create(['tenant_id' => $tenant->id, 'phone' => '67996001122', 'name' => 'Juliana Prado']);
        $plan = app(ClubService::class)->create([
            'name' => 'Mãos sempre feitas',
            'price' => 110,
            'uses_per_cycle' => $uses,
            'per_week' => $weekly,
            'per_package' => $package,
            'active' => true,
            'service_ids' => [$manicure->id],
        ]);
        $membership = app(ClubService::class)->enroll($customer, $plan);

        return [$tenant, $manicure, $customer, $membership];
    }

    protected function thursday(ClubMembership $membership, Service $service, array $extra = []): ClubStandingOrder
    {
        return $this->standing()->create($membership, array_merge([
            'weekday' => 4,
            'start_time' => '14:00',
            'service_id' => $service->id,
        ], $extra));
    }

    protected function booked(): Collection
    {
        return Appointment::withoutGlobalScope('tenant')->whereNotNull('club_standing_order_id')->orderBy('scheduled_date')->get();
    }

    protected function october(): Collection
    {
        return $this->booked()->filter(fn (Appointment $appointment) => $appointment->scheduled_date->toDateString() <= '2026-11-04')->values();
    }

    protected function dates(Collection $appointments): array
    {
        return $appointments->map(fn (Appointment $appointment) => $appointment->scheduled_date->toDateString())->values()->all();
    }

    protected function charge(ClubMembership $membership, string $start = '2026-10-05'): ClubCharge
    {
        return ClubCharge::withoutGlobalScope('tenant')->where('club_membership_id', $membership->id)->whereDate('period_start', $start)->firstOrFail();
    }

    public function test_a_fixed_slot_stays_reserved_for_the_next_months_as_pending(): void
    {
        [, $manicure, , $membership] = $this->studio();

        $slot = $this->thursday($membership, $manicure);
        $booked = $this->booked();

        $this->assertSame([
            '2026-10-08', '2026-10-15', '2026-10-22', '2026-10-29',
            '2026-11-05', '2026-11-12', '2026-11-19', '2026-11-26',
            '2026-12-10', '2026-12-17', '2026-12-24', '2026-12-31',
        ], $this->dates($booked));
        $booked->each(function (Appointment $appointment) use ($slot, $membership) {
            $this->assertSame(AppointmentStatus::Pendente, $appointment->status);
            $this->assertSame('14:00:00', $appointment->start_time);
            $this->assertSame($slot->id, $appointment->club_standing_order_id);
            $this->assertSame($membership->id, $appointment->club_membership_id);
            $this->assertSame(0.0, $appointment->amountDue());
        });

        $this->artisan('clube:pedidos-fixos')->assertSuccessful();
        $this->assertCount(12, $this->booked());
    }

    public function test_a_month_with_more_weeks_than_the_plan_stops_at_the_limit_without_warning(): void
    {
        Event::fake([ClubAlert::class]);
        [, $manicure, , $membership] = $this->studio();

        $this->standing()->create($membership, ['weekday' => 1, 'start_time' => '10:00', 'service_id' => $manicure->id]);

        $this->assertSame(['2026-10-05', '2026-10-12', '2026-10-19', '2026-10-26'], $this->dates($this->october()));
        Event::assertNotDispatched(ClubAlert::class);
    }

    public function test_paying_the_fee_confirms_the_reserved_slots(): void
    {
        [$tenant, $manicure, , $membership] = $this->studio();
        $this->thursday($membership, $manicure);

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, '/painel/clube/mensalidades/'.$this->charge($membership)->id.'/pagamento'), ['payment_method' => 1])
            ->assertRedirect();

        $this->assertSame([AppointmentStatus::Confirmado], $this->october()->pluck('status')->unique()->values()->all());
        $this->assertSame(8, $this->booked()->where('status', AppointmentStatus::Pendente)->count());
    }

    public function test_a_slot_created_after_the_payment_is_booked_confirmed(): void
    {
        [, $manicure, , $membership] = $this->studio();
        app(ClubService::class)->confirmCharge($this->charge($membership));

        $this->thursday($membership, $manicure);

        $this->assertSame([AppointmentStatus::Confirmado], $this->october()->pluck('status')->unique()->values()->all());
        $this->assertSame(8, $this->booked()->where('status', AppointmentStatus::Pendente)->count());
    }

    public function test_a_taken_time_is_skipped_and_the_owner_is_warned(): void
    {
        Event::fake([ClubAlert::class]);
        [$tenant, $manicure, , $membership] = $this->studio();

        app(RecurrenceService::class)->create($tenant, [
            'service_id' => $manicure->id,
            'scheduled_date' => '2026-10-15',
            'start_time' => '14:00',
            'customer_name' => 'Outra Cliente',
            'customer_phone' => '(67) 99123-4567',
        ]);

        $this->thursday($membership, $manicure);

        $this->assertSame(['2026-10-08', '2026-10-22', '2026-10-29'], $this->dates($this->october()));
        Event::assertDispatched(ClubAlert::class, fn (ClubAlert $alert) => $alert->tenant->is($tenant)
            && count($alert->skipped) === 1
            && str_contains($alert->skipped[0], 'Juliana Prado')
            && str_contains($alert->skipped[0], '15/10/2026')
            && str_contains($alert->title(), 'horário fixo')
            && str_contains($alert->body(), 'Horário fixo não marcado'));

        $this->artisan('clube:pedidos-fixos')->assertSuccessful();
        $this->assertCount(11, $this->booked());
    }

    public function test_an_unpaid_fee_cancels_the_reserved_slots_and_frees_the_agenda(): void
    {
        [$tenant, $manicure, , $membership] = $this->studio();
        $this->thursday($membership, $manicure);

        $this->travelTo(CarbonImmutable::parse('2026-10-11 06:00:00', 'America/Sao_Paulo'));
        $this->artisan('clube:mensalidades')->assertSuccessful();

        $this->assertSame(ClubMembershipStatus::Cancelada, $membership->refresh()->status);

        $all = Appointment::withoutGlobalScope('tenant')->orderBy('scheduled_date')->get()->keyBy(fn ($appointment) => $appointment->scheduled_date->toDateString());
        $this->assertSame(AppointmentStatus::Pendente, $all['2026-10-08']->status);

        foreach (['2026-10-15', '2026-10-29', '2026-11-19', '2026-12-31'] as $date) {
            $this->assertSame(AppointmentStatus::Cancelado, $all[$date]->status);
        }

        $this->assertSame(11, Appointment::withoutGlobalScope('tenant')->where('status', AppointmentStatus::Cancelado->value)->count());

        $this->assertTrue(app(AvailabilityService::class)->isSlotAvailable($tenant, $manicure, '2026-10-15', '14:00'));
    }

    public function test_each_payment_confirms_its_month_and_the_reservation_keeps_rolling(): void
    {
        [, $manicure, , $membership] = $this->studio();
        $this->thursday($membership, $manicure);
        app(ClubService::class)->confirmCharge($this->charge($membership));

        $this->travelTo(CarbonImmutable::parse('2026-11-05 06:00:00', 'America/Sao_Paulo'));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-11-05 06:10:00', 'America/Sao_Paulo'));
        $this->artisan('clube:pedidos-fixos')->assertSuccessful();

        $this->assertSame(4, $this->booked()->where('status', AppointmentStatus::Confirmado)->count());
        $this->assertSame(['2027-01-07', '2027-01-14', '2027-01-21', '2027-01-28'], $this->dates($this->booked()->filter(fn ($appointment) => $appointment->scheduled_date->year === 2027)));

        app(ClubService::class)->confirmCharge($this->charge($membership, '2026-11-05'));

        $this->assertSame(8, $this->booked()->where('status', AppointmentStatus::Confirmado)->count());
        $this->assertSame(['2026-11-05', '2026-11-12', '2026-11-19', '2026-11-26'], $this->dates(
            $this->booked()->where('status', AppointmentStatus::Confirmado)->filter(fn ($appointment) => $appointment->scheduled_date->month === 11)
        ));
    }

    public function test_the_reservation_reaches_as_far_as_the_agenda_opens(): void
    {
        [$tenant, $manicure, , $membership] = $this->studio();
        $tenant->update(['max_advance_days' => 150]);

        $this->thursday($membership, $manicure);

        $this->assertSame('2027-03-04', $this->booked()->last()->scheduled_date->toDateString());
    }

    public function test_moving_one_week_keeps_the_other_weeks_and_does_not_book_that_date_again(): void
    {
        [$tenant, $manicure, , $membership] = $this->studio();
        $this->thursday($membership, $manicure);
        $week = $this->booked()->first(fn ($appointment) => $appointment->scheduled_date->toDateString() === '2026-10-15');

        $this->actingAs($this->makeOwner($tenant))
            ->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$week->id}/reagendar"), ['scheduled_date' => '2026-10-13', 'start_time' => '10:00'])
            ->assertSessionHasNoErrors();

        $week->refresh();
        $this->assertSame('2026-10-13', $week->scheduled_date->toDateString());
        $this->assertSame($membership->id, $week->club_membership_id);

        $this->travelTo(CarbonImmutable::parse('2026-10-06 06:10:00', 'America/Sao_Paulo'));
        $this->artisan('clube:pedidos-fixos')->assertSuccessful();

        $dates = $this->dates($this->october());
        $this->assertNotContains('2026-10-15', $dates);
        $this->assertSame(['2026-10-08', '2026-10-13', '2026-10-22', '2026-10-29'], $dates);
    }

    public function test_a_weekly_plan_books_every_week_even_in_a_month_with_five(): void
    {
        [$tenant, $manicure, $customer, $membership] = $this->studio(1, weekly: true);

        $this->standing()->create($membership, ['weekday' => 1, 'start_time' => '10:00', 'service_id' => $manicure->id]);

        $this->assertSame(['2026-10-05', '2026-10-12', '2026-10-19', '2026-10-26', '2026-11-02'], $this->dates($this->october()));
        $this->assertSame('1 vez por semana', $membership->plan->usesLabel());

        $extra = app(RecurrenceService::class)->create($tenant, [
            'service_id' => $manicure->id,
            'scheduled_date' => '2026-10-14',
            'start_time' => '15:00',
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
        ])['created'][0];

        $this->assertNull($extra->refresh()->club_membership_id);
    }

    protected function charges(ClubMembership $membership): Collection
    {
        return ClubCharge::withoutGlobalScope('tenant')->where('club_membership_id', $membership->id)->orderBy('period_start')->get();
    }

    public function test_a_package_plan_renews_when_the_sessions_run_out(): void
    {
        [$tenant, $manicure, $customer, $membership] = $this->studio(4, package: true);
        $book = fn (string $date) => app(RecurrenceService::class)->create($tenant, [
            'service_id' => $manicure->id, 'scheduled_date' => $date, 'start_time' => '10:00',
            'customer_name' => $customer->name, 'customer_phone' => $customer->phone,
        ])['created'][0]->refresh();

        $first = $this->charges($membership)->first();
        $this->assertSame('Pacote de 4 atendimentos', $membership->plan->usesLabel());

        $sessions = collect(['2026-10-06', '2026-10-08', '2026-10-13', '2026-10-15'])->map($book);
        $sessions->each(fn ($appointment) => $this->assertSame($first->id, $appointment->club_charge_id));
        $this->assertCount(1, $this->charges($membership));

        $fifth = $book('2026-10-20');
        $renewal = $this->charges($membership)->last();

        $this->assertCount(2, $this->charges($membership));
        $this->assertSame($renewal->id, $fifth->club_charge_id);
        $this->assertSame('2026-10-20', $renewal->period_start->toDateString());
        $this->assertNull($renewal->paid_at);
        $this->assertSame(0.0, $fifth->amountDue());

        app(\App\Services\AppointmentService::class)->updateStatus($sessions[1], AppointmentStatus::Cancelado);
        $this->assertSame($first->id, $book('2026-10-22')->club_charge_id);
    }

    public function test_the_last_session_of_a_package_warns_the_owner_and_the_next_waits_for_the_payment(): void
    {
        Event::fake([ClubAlert::class]);
        [$tenant, $manicure, $customer, $membership] = $this->studio(2, package: true);
        $book = fn (string $date) => app(RecurrenceService::class)->create($tenant, [
            'service_id' => $manicure->id, 'scheduled_date' => $date, 'start_time' => '10:00',
            'customer_name' => $customer->name, 'customer_phone' => $customer->phone,
        ])['created'][0]->refresh();
        app(ClubService::class)->confirmCharge($this->charges($membership)->first());

        [$first, $second] = [$book('2026-10-06'), $book('2026-10-08')];
        $this->assertSame(AppointmentStatus::Confirmado, $second->status);

        app(AppointmentService::class)->updateStatus($first, AppointmentStatus::Concluido);
        Event::assertNotDispatched(ClubAlert::class);

        app(AppointmentService::class)->updateStatus($second, AppointmentStatus::Concluido);
        Event::assertDispatched(ClubAlert::class, fn (ClubAlert $alert) => $alert->renewals === ['Juliana Prado']
            && str_contains($alert->title(), 'renovação') && $alert->url() === '/painel/clube?aba=mensalidades');

        $renewal = $this->charges($membership)->last();
        $this->assertNull($renewal->paid_at);
        $this->assertCount(2, $this->charges($membership));

        $third = $book('2026-10-13');
        $this->assertSame($renewal->id, $third->club_charge_id);
        $this->assertSame(AppointmentStatus::Pendente, $third->status);
        $this->assertTrue(app(AppointmentService::class)->formatForPanel($third)['package_unpaid']);

        app(ClubService::class)->confirmCharge($renewal);
        $this->assertSame(AppointmentStatus::Confirmado, $third->refresh()->status);
    }

    public function test_a_package_used_up_without_marking_done_is_warned_once_in_the_morning(): void
    {
        Event::fake([ClubAlert::class]);
        [$tenant, $manicure, $customer, $membership] = $this->studio(2, package: true);
        app(ClubService::class)->confirmCharge($this->charges($membership)->first());

        foreach (['2026-10-06', '2026-10-08'] as $date) {
            app(RecurrenceService::class)->create($tenant, [
                'service_id' => $manicure->id, 'scheduled_date' => $date, 'start_time' => '10:00',
                'customer_name' => $customer->name, 'customer_phone' => $customer->phone,
            ]);
        }

        $this->travelTo(CarbonImmutable::parse('2026-10-09 06:00:00', 'America/Sao_Paulo'));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-10-10 06:00:00', 'America/Sao_Paulo'));
        $this->artisan('clube:mensalidades')->assertSuccessful();

        Event::assertDispatchedTimes(ClubAlert::class, 1);
        Event::assertDispatched(ClubAlert::class, fn (ClubAlert $alert) => $alert->renewals === ['Juliana Prado']);
        $this->assertCount(2, $this->charges($membership));
    }

    public function test_fixed_slots_on_a_package_are_confirmed_package_by_package(): void
    {
        [, $manicure, , $membership] = $this->studio(4, package: true);
        app(ClubService::class)->confirmCharge($this->charges($membership)->first());

        $this->thursday($membership, $manicure);

        $booked = $this->booked();
        $this->assertCount(13, $booked);
        $this->assertSame(4, $booked->where('status', AppointmentStatus::Confirmado)->count());
        $this->assertCount(4, $this->charges($membership));

        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00', 'America/Sao_Paulo'));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->assertSame(ClubMembershipStatus::Ativa, $membership->refresh()->status);

        app(ClubService::class)->confirmCharge($this->charges($membership)[1]);
        $this->assertSame(8, $this->booked()->where('status', AppointmentStatus::Confirmado)->count());
    }

    public function test_the_owner_creates_a_weekly_plan(): void
    {
        [$tenant, $manicure] = $this->studio();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/clube'), [
                'name' => 'Toda semana', 'price' => 120, 'limited' => true, 'uses_per_cycle' => 1, 'per_week' => true,
                'service_ids' => [$manicure->id], 'active' => true,
            ])->assertSessionHasNoErrors();

        $plan = \App\Models\ClubPlan::withoutGlobalScope('tenant')->where('name', 'Toda semana')->firstOrFail();
        $this->assertTrue($plan->countsWeekly());
        $this->assertSame('1 vez por semana', $plan->usesLabel());

        $this->actingAs($this->makeOwner($tenant, ['email' => 'outra@agenda.local']))
            ->post($this->tenantUrl($tenant, '/painel/clube'), [
                'name' => 'Pacote de 4', 'price' => 120, 'limited' => true, 'uses_per_cycle' => 4, 'per_week' => true, 'per_package' => true,
                'service_ids' => [$manicure->id], 'active' => true,
            ])->assertSessionHasNoErrors();

        $package = \App\Models\ClubPlan::withoutGlobalScope('tenant')->where('name', 'Pacote de 4')->firstOrFail();
        $this->assertTrue($package->isPackage());
        $this->assertFalse($package->per_week);
    }

    public function test_the_form_lists_only_the_club_services_and_refuses_others(): void
    {
        [$tenant, $manicure, , $membership] = $this->studio();
        $other = $this->makeService($tenant, 1, ['name' => 'Design de sobrancelha', 'price' => 40]);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, "/painel/clube/membros/{$membership->id}/horarios-fixos/novo"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Club/FixedSlot')
                ->where('services', fn ($services) => collect($services)->pluck('name')->all() === ['Manicure']));

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, "/painel/clube/membros/{$membership->id}/horarios-fixos"), ['weekday' => 4, 'start_time' => '14:00', 'service_id' => $other->id])
            ->assertSessionHasErrors('service_id');

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, "/painel/clube/membros/{$membership->id}/horarios-fixos"), ['weekday' => 4, 'start_time' => '14:00', 'service_id' => $manicure->id])
            ->assertRedirect('/painel/clube?aba=membros');

        $this->assertCount(12, $this->booked());

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/clube?aba=membros'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('members.0.standing_orders.0.label', 'Toda quinta, 14:00')
                ->where('members.0.standing_orders.0.detail', 'Manicure'));

        $this->assertSame(['awaiting_payment' => true], app(AppointmentService::class)->formatForPanel($this->booked()->first())['fixed_slot']);
    }

    public function test_a_fixed_slot_from_another_business_is_not_reachable(): void
    {
        [, $manicure, , $membership] = $this->studio();
        $slot = $this->thursday($membership, $manicure);
        $other = $this->makeTenant(['slug' => 'outra']);
        app(TenantContext::class)->set(null);

        $this->actingAs($this->makeOwner($other))->get($this->tenantUrl($other, "/painel/clube/horarios-fixos/{$slot->id}/editar"))->assertNotFound();
        $this->actingAs($this->makeOwner($other))->get($this->tenantUrl($other, "/painel/clube/membros/{$membership->id}/horarios-fixos/novo"))->assertNotFound();
    }
}
