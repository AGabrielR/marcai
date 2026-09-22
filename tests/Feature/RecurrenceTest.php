<?php

namespace Tests\Feature;

use App\Enums\RecurrenceFrequency;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Services\RecurrenceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class RecurrenceTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_weekly_dates_are_seven_days_apart(): void
    {
        $dates = app(RecurrenceService::class)->dates(RecurrenceFrequency::Semanal, '2026-09-24', 4);

        $this->assertSame(['2026-09-24', '2026-10-01', '2026-10-08', '2026-10-15'], $dates);
    }

    public function test_biweekly_dates_are_fourteen_days_apart(): void
    {
        $dates = app(RecurrenceService::class)->dates(RecurrenceFrequency::Quinzenal, '2026-09-24', 3);

        $this->assertSame(['2026-09-24', '2026-10-08', '2026-10-22'], $dates);
    }

    public function test_monthly_dates_keep_the_day_of_month(): void
    {
        $dates = app(RecurrenceService::class)->dates(RecurrenceFrequency::Mensal, '2026-01-31', 3);

        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $dates);
    }

    public function test_panel_creates_every_occurrence(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'customer_name' => 'Marina Alves',
                'customer_phone' => '(11) 98811-2233',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 4,
            ])
            ->assertRedirect(route('panel.appointments.index'));

        $appointments = Appointment::withoutGlobalScope('tenant')->orderBy('scheduled_date')->get();

        $this->assertCount(4, $appointments);
        $this->assertNotNull($appointments->first()->series_id);
        $this->assertSame(1, AppointmentSeries::withoutGlobalScope('tenant')->count());

        $expected = CarbonImmutable::parse($date)->addWeeks(3)->toDateString();
        $this->assertSame($expected, $appointments->last()->scheduled_date->toDateString());
    }

    public function test_single_occurrence_does_not_create_a_series(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Marina Alves',
                'customer_phone' => '(11) 98811-2233',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(1, Appointment::withoutGlobalScope('tenant')->count());
        $this->assertSame(0, AppointmentSeries::withoutGlobalScope('tenant')->count());
        $this->assertNull(Appointment::withoutGlobalScope('tenant')->first()->series_id);
    }

    public function test_occupied_dates_are_skipped_instead_of_failing(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $date = $this->nextWeekday();
        $conflict = CarbonImmutable::parse($date)->addWeek()->toDateString();

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $conflict,
            'start_time' => '10:00',
            'customer_name' => 'Outro cliente',
            'customer_phone' => '(11) 90000-0000',
        ])->assertRedirect();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'customer_name' => 'Marina Alves',
                'customer_phone' => '(11) 98811-2233',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 3,
            ])
            ->assertRedirect();

        $series = Appointment::withoutGlobalScope('tenant')->where('customer_name', 'Marina Alves')->get();

        $this->assertCount(2, $series);
        $this->assertNotContains($conflict, $series->pluck('scheduled_date')->map->toDateString()->all());
    }

    public function test_cancelling_a_series_removes_future_appointments(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Marina Alves',
                'customer_phone' => '(11) 98811-2233',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 4,
            ]);

        $series = AppointmentSeries::withoutGlobalScope('tenant')->first();

        $this->actingAs($this->makeOwner($tenant))
            ->delete($this->tenantUrl($tenant, "/painel/recorrencias/{$series->id}"))
            ->assertRedirect();

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());
        $this->assertSame(0, AppointmentSeries::withoutGlobalScope('tenant')->count());
    }

    public function test_guest_cannot_create_appointments_from_the_panel(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
            'frequency' => RecurrenceFrequency::Semanal->value,
            'occurrences' => 4,
        ])->assertRedirect(route('login'));

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());
    }
}
