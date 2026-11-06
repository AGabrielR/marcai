<?php

namespace Tests\Feature;

use App\Enums\AnyProfessionalRule;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AnyProfessionalTest extends TenantTestCase
{
    use RefreshDatabase;

    protected int $phone = 0;

    protected function team(array $attributes = []): array
    {
        $tenant = $this->makeTenant(array_merge(['professionals_enabled' => true], $attributes));
        $service = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos', 'sort_order' => 0]);
        $rodrigo = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rodrigo', 'sort_order' => 1]);

        return [$tenant, $service, $marcos, $rodrigo];
    }

    protected function book(Tenant $tenant, Service $service, string $date, string $time, array $extra = [])
    {
        $this->phone++;

        return $this->from($this->tenantUrl($tenant))->post($this->tenantUrl($tenant, '/agendar'), array_merge([
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => $time,
            'customer_name' => 'Cliente '.$this->phone,
            'customer_phone' => sprintf('(11) 98888-%04d', $this->phone),
        ], $extra));
    }

    protected function latest(): Appointment
    {
        return Appointment::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    protected function anySlots(Tenant $tenant, Service $service, string $date, string $extra = ''): Collection
    {
        return collect($this->getJson($this->tenantUrl($tenant, "/disponibilidade?service={$service->id}&date={$date}&professional=any{$extra}"))->json('slots'))->keyBy('time');
    }

    public function test_without_preference_a_time_is_free_while_anyone_on_the_team_is_free(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team();
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $marcos->id])->assertSessionHasNoErrors();
        $this->assertTrue($this->anySlots($tenant, $service, $date)['10:00']['available']);

        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $rodrigo->id])->assertSessionHasNoErrors();
        $this->assertFalse($this->anySlots($tenant, $service, $date)['10:00']['available']);
        $this->assertTrue($this->anySlots($tenant, $service, $date)['10:30']['available']);
    }

    public function test_the_calendar_counts_the_free_times_of_the_whole_team(): void
    {
        [$tenant, $service, $marcos] = $this->team();
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $marcos->id])->assertSessionHasNoErrors();

        $any = collect($this->getJson($this->tenantUrl($tenant, "/disponibilidade?service={$service->id}&date={$date}&professional=any"))->json('calendar'))->keyBy('date');
        $alone = collect($this->getJson($this->tenantUrl($tenant, "/disponibilidade?service={$service->id}&date={$date}&professional={$marcos->id}"))->json('calendar'))->keyBy('date');

        $this->assertSame($alone[$date]['available_count'] + 1, $any[$date]['available_count']);
    }

    public function test_booking_without_preference_goes_to_someone_free_and_is_marked_as_chosen_by_the_agenda(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team();
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $marcos->id])->assertSessionHasNoErrors();
        $this->book($tenant, $service, $date, '10:00', ['any_professional' => true])->assertSessionHasNoErrors();

        $this->assertSame($rodrigo->id, $this->latest()->professional_id);
        $this->assertTrue($this->latest()->auto_assigned);
        $this->assertFalse(Appointment::withoutGlobalScope('tenant')->oldest('id')->first()->auto_assigned);
    }

    public function test_when_nobody_is_free_the_booking_is_refused(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team();
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $marcos->id]);
        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $rodrigo->id]);

        $this->book($tenant, $service, $date, '10:00', ['any_professional' => true])->assertSessionHasErrors('start_time');
        $this->assertSame(2, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_the_default_rule_gives_it_to_whoever_has_fewer_bookings_that_day(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team();
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '14:00', ['any_professional' => true])->assertSessionHasNoErrors();
        $this->assertSame($marcos->id, $this->latest()->professional_id);

        $this->book($tenant, $service, $date, '15:00', ['any_professional' => true])->assertSessionHasNoErrors();
        $this->assertSame($rodrigo->id, $this->latest()->professional_id);

        $this->book($tenant, $service, $date, '16:00', ['professional_id' => $marcos->id])->assertSessionHasNoErrors();
        $this->book($tenant, $service, $date, '17:00', ['any_professional' => true])->assertSessionHasNoErrors();
        $this->assertSame($rodrigo->id, $this->latest()->professional_id);
    }

    public function test_cancelled_bookings_do_not_count_as_work_that_day(): void
    {
        [$tenant, $service, $marcos] = $this->team();
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '09:00', ['professional_id' => $marcos->id]);
        $this->latest()->update(['status' => AppointmentStatus::Cancelado]);

        $this->book($tenant, $service, $date, '14:00', ['any_professional' => true])->assertSessionHasNoErrors();
        $this->assertSame($marcos->id, $this->latest()->professional_id);
    }

    public function test_the_display_order_rule_always_gives_it_to_the_first_free_one(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team(['any_professional_rule' => AnyProfessionalRule::OrdemDeExibicao]);
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '14:00', ['any_professional' => true]);
        $this->book($tenant, $service, $date, '15:00', ['any_professional' => true]);
        $this->assertSame([$marcos->id, $marcos->id], Appointment::withoutGlobalScope('tenant')->orderBy('id')->pluck('professional_id')->all());

        $this->book($tenant, $service, $date, '15:00', ['any_professional' => true]);
        $this->assertSame($rodrigo->id, $this->latest()->professional_id);
    }

    public function test_the_rotation_rule_takes_turns_across_days(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team(['any_professional_rule' => AnyProfessionalRule::Revezamento]);
        $monday = $this->nextWeekday(1);
        $tuesday = $this->nextWeekday(2);

        $this->book($tenant, $service, $monday, '09:00', ['professional_id' => $rodrigo->id]);
        $this->book($tenant, $service, $monday, '14:00', ['any_professional' => true]);
        $this->book($tenant, $service, $tuesday, '14:00', ['any_professional' => true]);
        $this->book($tenant, $service, $tuesday, '15:00', ['any_professional' => true]);

        $this->assertSame(
            [$rodrigo->id, $marcos->id, $rodrigo->id, $marcos->id],
            Appointment::withoutGlobalScope('tenant')->orderBy('id')->pluck('professional_id')->all()
        );
    }

    public function test_only_people_who_do_the_service_at_that_location_are_chosen(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team(['locations_enabled' => true]);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Centro']);
        $bairro = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Bairro']);
        $beard = $this->makeService($tenant, 1, ['name' => 'Barba']);
        $wesley = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Wesley', 'sort_order' => 2]);
        $marcos->locations()->sync([$centro->id]);
        $rodrigo->locations()->sync([$bairro->id]);
        $wesley->services()->sync([$beard->id]);
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '10:00', ['location_id' => $centro->id, 'professional_id' => $marcos->id])->assertSessionHasNoErrors();

        $this->assertFalse($this->anySlots($tenant, $service, $date, "&location={$centro->id}")['10:00']['available']);
        $this->book($tenant, $service, $date, '10:00', ['location_id' => $centro->id, 'any_professional' => true])->assertSessionHasErrors('start_time');

        $this->book($tenant, $beard, $date, '10:00', ['location_id' => $centro->id, 'any_professional' => true])->assertSessionHasNoErrors();
        $this->assertSame($wesley->id, $this->latest()->professional_id);
    }

    public function test_a_class_without_preference_uses_a_teacher_with_seats(): void
    {
        [$tenant, , $marcos, $rodrigo] = $this->team();
        $class = $this->makeService($tenant, 1, ['name' => 'Funcional', 'capacity' => 2]);
        $date = $this->nextWeekday();

        $this->book($tenant, $class, $date, '10:00', ['professional_id' => $marcos->id])->assertSessionHasNoErrors();
        $this->book($tenant, $class, $date, '10:00', ['professional_id' => $marcos->id])->assertSessionHasNoErrors();

        $slot = $this->anySlots($tenant, $class, $date)['10:00'];
        $this->assertTrue($slot['available']);
        $this->assertSame(2, $slot['remaining']);

        $this->book($tenant, $class, $date, '10:00', ['any_professional' => true])->assertSessionHasNoErrors();
        $this->assertSame($rodrigo->id, $this->latest()->professional_id);
    }

    public function test_the_owner_can_turn_it_off_and_then_the_site_refuses_it(): void
    {
        [$tenant, $service] = $this->team(['any_professional_enabled' => false]);

        $this->book($tenant, $service, $this->nextWeekday(), '10:00', ['any_professional' => true])->assertSessionHasErrors('professional_id');
        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());

        $this->get($this->tenantUrl($tenant))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('anyProfessional', false));
    }

    public function test_the_public_page_offers_it_when_there_are_two_or_more_people(): void
    {
        [$tenant] = $this->team();

        $this->get($this->tenantUrl($tenant))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('anyProfessional', true));
    }

    public function test_the_owner_saves_the_option_and_the_rule_in_settings(): void
    {
        [$tenant] = $this->team();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/configuracoes'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('settings.any_professional_enabled', true)
                ->where('settings.any_professional_rule', AnyProfessionalRule::MenosNoDia->value)
                ->has('anyProfessionalRules', 3));

        $this->actingAs($owner)->put($this->tenantUrl($tenant, '/painel/configuracoes'), [
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 0,
            'max_advance_days' => 60,
            'reminder_minutes_before' => 60,
            'professionals_enabled' => true,
            'any_professional_enabled' => false,
            'any_professional_rule' => AnyProfessionalRule::Revezamento->value,
            'whatsapp_template' => 'Oi {nome}',
            'timezone' => 'America/Sao_Paulo',
        ])->assertSessionHasNoErrors();

        $tenant->refresh();
        $this->assertFalse($tenant->any_professional_enabled);
        $this->assertSame(AnyProfessionalRule::Revezamento, $tenant->any_professional_rule);
    }

    public function test_the_panel_picks_someone_free_and_keeps_the_same_person_across_a_series(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team();
        $owner = $this->makeOwner($tenant);
        $first = $this->nextWeekday();
        $third = \Carbon\CarbonImmutable::parse($first)->addWeeks(2)->toDateString();

        $this->book($tenant, $service, $first, '09:00', ['professional_id' => $marcos->id]);
        $this->book($tenant, $service, $third, '10:00', ['professional_id' => $rodrigo->id]);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
            'service_id' => $service->id,
            'scheduled_date' => $first,
            'start_time' => '10:00',
            'customer_name' => 'Cliente do pacote',
            'customer_phone' => '(11) 97777-0000',
            'frequency' => 1,
            'occurrences' => 3,
        ])->assertSessionHasNoErrors();

        $series = Appointment::withoutGlobalScope('tenant')->whereNotNull('series_id')->orderBy('scheduled_date')->get();

        $this->assertCount(3, $series);
        $this->assertSame([$rodrigo->id, $rodrigo->id, $marcos->id], $series->pluck('professional_id')->all());
        $this->assertTrue($series->every(fn (Appointment $item) => $item->auto_assigned));
    }

    public function test_panel_availability_without_a_professional_joins_the_team(): void
    {
        [$tenant, $service, $marcos, $rodrigo] = $this->team();
        $owner = $this->makeOwner($tenant);
        $date = $this->nextWeekday();

        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $marcos->id]);

        $free = fn () => collect($this->actingAs($owner)->getJson($this->tenantUrl($tenant, "/painel/agendamentos/disponibilidade?service={$service->id}&date={$date}"))->json('slots'))->keyBy('time');

        $this->assertTrue($free()['10:00']['available']);

        $this->book($tenant, $service, $date, '10:00', ['professional_id' => $rodrigo->id]);
        $this->assertFalse($free()['10:00']['available']);
    }
}
