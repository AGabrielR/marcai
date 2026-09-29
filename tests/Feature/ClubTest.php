<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ClubMembershipStatus;
use App\Enums\TenantMode;
use App\Events\ClubAlert;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Models\ClubMembership;
use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClubService;
use App\Services\PaymentService;
use App\Services\ReportService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ClubTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function clubs(): ClubService
    {
        return app(ClubService::class);
    }

    protected function salon(array $attributes = []): array
    {
        $tenant = $this->makeTenant(array_merge(['slug' => 'salao', 'phone' => '(11) 3333-1010'], $attributes));
        app(TenantContext::class)->set($tenant);

        $manicure = $this->makeService($tenant, 1, ['name' => 'Manicure', 'price' => 40]);
        $pedicure = $this->makeService($tenant, 1, ['name' => 'Pedicure', 'price' => 50]);
        $customer = Customer::create(['tenant_id' => $tenant->id, 'phone' => '11987654321', 'name' => 'Juliana Alves']);

        return [$tenant, $manicure, $pedicure, $customer];
    }

    protected function plan(Service $service, ?int $uses = 4, float $price = 120): ClubPlan
    {
        return $this->clubs()->create([
            'name' => $uses ? 'Clube da Unha' : 'Unha à vontade',
            'price' => $price,
            'uses_per_cycle' => $uses,
            'active' => true,
            'service_ids' => [$service->id],
        ]);
    }

    protected function visit(Tenant $tenant, Customer $customer, Service $service, string $date, array $extra = []): Appointment
    {
        $appointment = Appointment::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'customer_name' => $customer->name,
            'customer_phone' => '(11) 98765-4321',
            'scheduled_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'status' => AppointmentStatus::Confirmado,
            'price' => $service->price,
            'professional_id' => null,
            'location_id' => null,
        ], $extra));

        $this->clubs()->cover($appointment);

        return $appointment->refresh();
    }

    public function test_the_club_month_counts_from_the_day_the_customer_joined(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $membership = $this->clubs()->enroll($customer, $this->plan($manicure), ['started_on' => '2026-01-31']);

        [$start, $end] = $this->clubs()->periodFor($membership, '2026-03-10');

        $this->assertSame('2026-02-28', $start->toDateString());
        $this->assertSame('2026-03-30', $end->toDateString());
        $this->assertNull($this->clubs()->periodFor($membership, '2026-01-30'));
    }

    public function test_a_limited_plan_covers_up_to_the_monthly_uses_and_resets_next_month(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->clubs()->enroll($customer, $this->plan($manicure, 2), ['started_on' => '2026-10-01']);

        $first = $this->visit($tenant, $customer, $manicure, '2026-10-05');
        $second = $this->visit($tenant, $customer, $manicure, '2026-10-12');
        $third = $this->visit($tenant, $customer, $manicure, '2026-10-19');
        $nextMonth = $this->visit($tenant, $customer, $manicure, '2026-11-02');

        $this->assertNotNull($first->club_membership_id);
        $this->assertNotNull($second->club_membership_id);
        $this->assertNull($third->club_membership_id);
        $this->assertNotNull($nextMonth->club_membership_id);
    }

    public function test_an_unlimited_plan_covers_every_visit_but_only_its_services(): void
    {
        [$tenant, $manicure, $pedicure, $customer] = $this->salon();
        $this->clubs()->enroll($customer, $this->plan($manicure, null), ['started_on' => '2026-10-01']);

        foreach (['2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06'] as $date) {
            $this->assertNotNull($this->visit($tenant, $customer, $manicure, $date)->club_membership_id);
        }

        $this->assertNull($this->visit($tenant, $customer, $pedicure, '2026-10-07')->club_membership_id);
    }

    public function test_cancelling_a_covered_visit_gives_the_use_back(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->clubs()->enroll($customer, $this->plan($manicure, 1), ['started_on' => '2026-10-01']);

        $covered = $this->visit($tenant, $customer, $manicure, '2026-10-05');
        $this->assertNull($this->visit($tenant, $customer, $manicure, '2026-10-06')->club_membership_id);

        $covered->update(['status' => AppointmentStatus::Cancelado]);

        $this->assertNotNull($this->visit($tenant, $customer, $manicure, '2026-10-07')->club_membership_id);
    }

    public function test_a_public_booking_by_a_member_is_covered_but_the_public_page_shows_nothing_of_it(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->clubs()->enroll($customer, $this->plan($manicure));
        app(TenantContext::class)->set(null);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $manicure->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Juliana',
            'customer_phone' => '(11) 98765-4321',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $appointment = Appointment::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
        $this->assertNotNull($appointment->club_membership_id);

        $this->get($this->tenantUrl($tenant, "/agendamento/{$appointment->code}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('appointment.club')
                ->where('appointment.price', '40.00')
            );
    }

    public function test_the_booking_page_offers_the_clubs_without_any_member_data(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->clubs()->enroll($customer, $this->plan($manicure));
        app(TenantContext::class)->set(null);

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('clubs', 1)
                ->where('clubs.0.name', 'Clube da Unha')
                ->where('clubs.0.service_ids', [$manicure->id])
                ->where('clubs.0.join_url', fn ($url) => str_starts_with($url, 'https://wa.me/551133331010?text='))
                ->missing('clubs.0.members_count')
            );
    }

    public function test_covered_visits_leave_revenue_and_open_payments_and_the_paid_fee_enters(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        $membership = $this->clubs()->enroll($customer, $this->plan($manicure));

        $this->visit($tenant, $customer, $manicure, $today, ['status' => AppointmentStatus::Concluido]);
        $other = Customer::create(['tenant_id' => $tenant->id, 'phone' => '11911112222', 'name' => 'Avulsa']);
        $this->visit($tenant, $other, $manicure, $today, ['status' => AppointmentStatus::Concluido]);

        $this->assertSame(1, app(PaymentService::class)->pending($tenant)->count());

        $charge = ClubCharge::where('club_membership_id', $membership->id)->firstOrFail();
        $this->clubs()->confirmCharge($charge);

        $daily = collect(app(ReportService::class)->forTenant($tenant)['periods'])->firstWhere('key', 'daily');

        $this->assertEquals(160.0, $daily['revenue']);
        $this->assertEquals(120.0, $daily['club_revenue']);
    }

    public function test_pausing_releases_upcoming_visits_and_reactivating_covers_them_again(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $membership = $this->clubs()->enroll($customer, $this->plan($manicure));
        $upcoming = $this->visit($tenant, $customer, $manicure, CarbonImmutable::now($tenant->timezone)->addDays(3)->toDateString());

        $this->assertNotNull($upcoming->club_membership_id);

        $this->clubs()->changeStatus($membership, ClubMembershipStatus::Pausada);
        $this->assertNull($upcoming->refresh()->club_membership_id);

        $this->clubs()->changeStatus($membership->refresh(), ClubMembershipStatus::Ativa);
        $this->assertNotNull($upcoming->refresh()->club_membership_id);
    }

    public function test_enrolling_links_the_upcoming_visits_already_booked(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $upcoming = $this->visit($tenant, $customer, $manicure, CarbonImmutable::now($tenant->timezone)->addDays(2)->toDateString());
        $this->assertNull($upcoming->club_membership_id);

        $this->clubs()->enroll($customer, $this->plan($manicure));

        $this->assertNotNull($upcoming->refresh()->club_membership_id);
    }

    public function test_a_customer_cannot_join_the_same_club_twice(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $plan = $this->plan($manicure);
        $this->clubs()->enroll($customer, $plan);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/clube/membros'), ['customer_id' => $customer->id, 'club_plan_id' => $plan->id])
            ->assertSessionHasErrors('club_plan_id');

        $this->assertSame(1, ClubMembership::count());
    }

    public function test_the_monthly_fee_is_created_once_per_club_month(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00', $tenant->timezone));
        $this->clubs()->enroll($customer, $this->plan($manicure));

        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->assertSame(1, ClubCharge::count());
        $this->clubs()->confirmCharge(ClubCharge::firstOrFail());

        $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->artisan('clube:mensalidades')->assertSuccessful();

        $this->assertSame(['2026-10-01', '2026-11-01'], ClubCharge::orderBy('period_start')->get()->map(fn ($charge) => $charge->period_start->toDateString())->all());
    }

    public function test_the_owner_can_take_a_visit_out_of_the_club_and_back(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->clubs()->enroll($customer, $this->plan($manicure, 1));
        $visit = $this->visit($tenant, $customer, $manicure, CarbonImmutable::now($tenant->timezone)->addDay()->toDateString());
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$visit->id}/clube"), ['covered' => false]);
        $this->assertNull($visit->refresh()->club_membership_id);

        $this->actingAs($owner)->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$visit->id}/clube"), ['covered' => true]);
        $this->assertNotNull($visit->refresh()->club_membership_id);

        $other = $this->visit($tenant, $customer, $manicure, CarbonImmutable::now($tenant->timezone)->addDays(2)->toDateString());
        $this->actingAs($owner)
            ->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$other->id}/clube"), ['covered' => true])
            ->assertSessionHas('error');
        $this->assertNull($other->refresh()->club_membership_id);
    }

    public function test_the_customer_total_counts_fees_and_not_the_covered_visits(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $membership = $this->clubs()->enroll($customer, $this->plan($manicure));
        $this->visit($tenant, $customer, $manicure, CarbonImmutable::now($tenant->timezone)->toDateString(), ['status' => AppointmentStatus::Concluido]);
        $this->clubs()->confirmCharge(ClubCharge::where('club_membership_id', $membership->id)->firstOrFail());

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary.spent', 120)
                ->has('clubs', 1)
                ->where('history.0.club.plan', 'Clube da Unha')
            );
    }

    public function test_the_owner_creates_a_club_from_the_panel(): void
    {
        [$tenant, $manicure] = $this->salon();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/clube'), [
                'name' => 'Barba em dia',
                'price' => 89,
                'limited' => false,
                'uses_per_cycle' => null,
                'active' => true,
                'service_ids' => [$manicure->id],
            ])
            ->assertRedirect($this->tenantUrl($tenant, '/painel/clube'))
            ->assertSessionHasNoErrors();

        $this->assertNull(ClubPlan::firstOrFail()->uses_per_cycle);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/clube'), [
                'name' => 'Sem número',
                'price' => 50,
                'limited' => true,
                'service_ids' => [$manicure->id],
            ])
            ->assertSessionHasErrors('uses_per_cycle');
    }

    public function test_a_club_cannot_include_a_service_from_another_business(): void
    {
        [$tenant] = $this->salon();
        $other = $this->makeTenant(['slug' => 'outro']);
        $foreign = $this->makeService($other, 1, ['name' => 'Alheio']);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/clube'), [
                'name' => 'Invasor',
                'price' => 10,
                'limited' => true,
                'uses_per_cycle' => 1,
                'service_ids' => [$foreign->id],
            ])
            ->assertSessionHasErrors('service_ids.0');
    }

    public function test_staff_cannot_open_the_club_and_a_shop_does_not_have_it(): void
    {
        [$tenant] = $this->salon();
        $staff = User::factory()->staffOf($tenant)->create();

        $this->actingAs($staff)->get($this->tenantUrl($tenant, '/painel/clube'))->assertForbidden();

        $shop = $this->makeTenant(['slug' => 'doces', 'mode' => TenantMode::Produtos]);
        $this->actingAs($this->makeOwner($shop))->get($this->tenantUrl($shop, '/painel/clube'))->assertNotFound();
    }

    public function test_a_plan_from_another_business_is_not_reachable(): void
    {
        [$tenant, $manicure] = $this->salon();
        $plan = $this->plan($manicure);
        $other = $this->makeTenant(['slug' => 'outro']);
        app(TenantContext::class)->set(null);

        $this->actingAs($this->makeOwner($other))
            ->get($this->tenantUrl($other, "/painel/clube/{$plan->id}/editar"))
            ->assertNotFound();
    }

    public function test_a_fee_unpaid_for_more_than_five_days_ends_the_membership(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00', $tenant->timezone));
        $membership = $this->clubs()->enroll($customer, $this->plan($manicure));
        $upcoming = $this->visit($tenant, $customer, $manicure, '2026-10-20');
        $this->assertNotNull($upcoming->club_membership_id);

        $this->travelTo(CarbonImmutable::parse('2026-10-06 09:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->assertSame(ClubMembershipStatus::Ativa, $membership->refresh()->status);

        $this->travelTo(CarbonImmutable::parse('2026-10-07 09:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();

        $membership->refresh();
        $this->assertSame(ClubMembershipStatus::Cancelada, $membership->status);
        $this->assertSame(ClubService::UNPAID_REASON, $membership->cancellation_reason);
        $this->assertNull($upcoming->refresh()->club_membership_id);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/clube?aba=membros'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('members.0.status.value', ClubMembershipStatus::Cancelada->value)
                ->where('members.0.cancellation_reason', ClubService::UNPAID_REASON)
            );
    }

    public function test_a_paid_fee_keeps_the_membership_and_the_renewal_charges_the_next_month(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00', $tenant->timezone));
        $membership = $this->clubs()->enroll($customer, $this->plan($manicure));
        $this->clubs()->confirmCharge(ClubCharge::firstOrFail());

        $this->travelTo(CarbonImmutable::parse('2026-10-20 09:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->assertSame(ClubMembershipStatus::Ativa, $membership->refresh()->status);

        $this->travelTo(CarbonImmutable::parse('2026-11-01 09:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        $this->assertSame(2, ClubCharge::count());
        $this->assertSame(ClubMembershipStatus::Ativa, $membership->refresh()->status);
    }

    public function test_the_owner_edits_a_membership_plan_and_price(): void
    {
        [$tenant, $manicure, $pedicure, $customer] = $this->salon();
        $membership = $this->clubs()->enroll($customer, $this->plan($manicure));
        $feet = $this->clubs()->create(['name' => 'Pé em dia', 'price' => 90, 'uses_per_cycle' => null, 'active' => true, 'service_ids' => [$pedicure->id]]);
        $hands = $this->visit($tenant, $customer, $manicure, CarbonImmutable::now($tenant->timezone)->addDays(2)->toDateString());
        $feetVisit = $this->visit($tenant, $customer, $pedicure, CarbonImmutable::now($tenant->timezone)->addDays(3)->toDateString());
        $this->assertNotNull($hands->club_membership_id);
        $this->assertNull($feetVisit->club_membership_id);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/clube/membros/{$membership->id}"), ['club_plan_id' => $feet->id, 'price' => 80])
            ->assertSessionHasNoErrors();

        $membership->refresh();
        $this->assertSame($feet->id, $membership->club_plan_id);
        $this->assertEquals(80, (float) $membership->price);
        $this->assertEquals(80, (float) ClubCharge::where('club_membership_id', $membership->id)->firstOrFail()->amount);
        $this->assertNull($hands->refresh()->club_membership_id);
        $this->assertSame($membership->id, $feetVisit->refresh()->club_membership_id);
    }

    public function test_the_owner_is_warned_on_the_last_day_and_when_the_membership_ends(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00', $tenant->timezone));
        $this->clubs()->enroll($customer, $this->plan($manicure));

        Event::fake([ClubAlert::class]);

        $this->travelTo(CarbonImmutable::parse('2026-10-03 06:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        Event::assertNotDispatched(ClubAlert::class);

        $this->travelTo(CarbonImmutable::parse('2026-10-06 06:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        Event::assertDispatched(ClubAlert::class, fn (ClubAlert $alert) => $alert->ending === ['Juliana Alves']
            && $alert->cancelled === []
            && $alert->title() === 'Assinatura do clube encerra amanhã');

        $this->travelTo(CarbonImmutable::parse('2026-10-07 06:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();
        Event::assertDispatched(ClubAlert::class, fn (ClubAlert $alert) => $alert->cancelled === ['Juliana Alves']
            && str_contains($alert->body(), 'Sem pagamento: Juliana Alves'));
    }

    public function test_the_owner_is_warned_about_the_new_monthly_fee(): void
    {
        [$tenant, $manicure, , $customer] = $this->salon();
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00', $tenant->timezone));
        $this->clubs()->enroll($customer, $this->plan($manicure));
        $this->clubs()->confirmCharge(ClubCharge::firstOrFail());

        Event::fake([ClubAlert::class]);

        $this->travelTo(CarbonImmutable::parse('2026-11-01 06:00', $tenant->timezone));
        $this->artisan('clube:mensalidades')->assertSuccessful();

        Event::assertDispatched(ClubAlert::class, fn (ClubAlert $alert) => $alert->created === ['Juliana Alves']
            && $alert->title() === '1 mensalidade do clube para cobrar'
            && $alert->broadcastAs() === 'club.alert'
            && $alert->tenant->is($tenant));
    }
}
