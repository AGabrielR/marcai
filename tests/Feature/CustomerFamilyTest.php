<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\ClubService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class CustomerFamilyTest extends TenantTestCase
{
    use RefreshDatabase;

    protected const PHONE = '(11) 98765-4321';

    protected function shop(): array
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);
        $service = $this->makeService($tenant, 1, ['name' => 'Corte', 'price' => 40]);

        return [$tenant, $service];
    }

    protected function book(Tenant $tenant, Service $service, string $name, string $time = '10:00', string $phone = self::PHONE): Appointment
    {
        app(TenantContext::class)->set(null);

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.'.random_int(0, 250).'.'.random_int(1, 250)])
            ->from($this->tenantUrl($tenant, '/'))
            ->post($this->tenantUrl($tenant, '/agendar'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => $time,
                'customer_name' => $name,
                'customer_phone' => $phone,
            ])
            ->assertSessionHasNoErrors();

        return Appointment::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    protected function customer(string $name): Customer
    {
        return Customer::withoutGlobalScope('tenant')->where('name', $name)->firstOrFail();
    }

    protected function plan(Tenant $tenant, Service $service): ClubPlan
    {
        app(TenantContext::class)->set($tenant);

        return app(ClubService::class)->create([
            'name' => 'Clube Corte',
            'price' => 80,
            'uses_per_cycle' => 2,
            'active' => true,
            'service_ids' => [$service->id],
        ]);
    }

    public function test_a_different_name_on_the_same_phone_becomes_a_family_member_with_its_own_club(): void
    {
        [$tenant, $service] = $this->shop();

        $father = $this->book($tenant, $service, 'Carlos Mendes', '09:00');
        $son = $this->book($tenant, $service, 'Pedro Mendes', '10:00');

        $carlos = $this->customer('Carlos Mendes');
        $pedro = $this->customer('Pedro Mendes');

        $this->assertSame($carlos->id, $father->customer_id);
        $this->assertSame($pedro->id, $son->customer_id);
        $this->assertSame($carlos->id, $pedro->guardian_id);
        $this->assertNull($pedro->phone);
        $this->assertNull($pedro->reviewed_at);
        $this->assertSame('11987654321', $pedro->contactPhone());
        $this->assertFalse($son->customer_unsure);

        app(ClubService::class)->enroll($pedro, $this->plan($tenant, $service));

        $covered = $this->book($tenant, $service, 'Pedro Mendes', '11:00');
        $notCovered = $this->book($tenant, $service, 'Carlos Mendes', '11:30');

        $this->assertNotNull($covered->club_membership_id);
        $this->assertSame($pedro->id, $covered->clubMembership->customer_id);
        $this->assertNull($notCovered->club_membership_id);
    }

    public function test_father_and_son_with_the_same_first_name_stay_apart_and_a_bare_first_name_asks_to_check(): void
    {
        [$tenant, $service] = $this->shop();

        $this->book($tenant, $service, 'Antonio Reis', '09:00');
        $son = $this->book($tenant, $service, 'Antonio Gabriel', '10:00');

        $father = $this->customer('Antonio Reis');
        $gabriel = $this->customer('Antonio Gabriel');

        $this->assertSame($gabriel->id, $son->customer_id);
        $this->assertSame($father->id, $gabriel->guardian_id);

        $again = $this->book($tenant, $service, 'antônio gabriel', '11:00');
        $this->assertSame($gabriel->id, $again->customer_id);

        $bare = $this->book($tenant, $service, 'Antonio', '11:30');
        $this->assertSame($father->id, $bare->customer_id);
        $this->assertTrue($bare->customer_unsure);
        $this->assertSame(2, Customer::withoutGlobalScope('tenant')->count());
    }

    public function test_short_and_partial_names_find_the_right_person_and_are_learned(): void
    {
        [$tenant, $service] = $this->shop();

        $this->book($tenant, $service, 'Juliana Alves', '09:00');
        $this->book($tenant, $service, 'Pedro Mendes', '09:30');

        $ju = $this->book($tenant, $service, 'Ju', '10:00');
        $pedro = $this->book($tenant, $service, 'pedro', '10:30');

        $this->assertSame($this->customer('Juliana Alves')->id, $ju->customer_id);
        $this->assertSame($this->customer('Pedro Mendes')->id, $pedro->customer_id);
        $this->assertSame(2, Customer::withoutGlobalScope('tenant')->count());
        $this->assertContains('pedro', $this->customer('Pedro Mendes')->aliases);
    }

    public function test_a_full_name_after_a_single_name_stays_with_that_person_but_asks_to_check(): void
    {
        [$tenant, $service] = $this->shop();

        $this->book($tenant, $service, 'Carlos', '09:00');
        $full = $this->book($tenant, $service, 'Carlos Mendes', '10:00');

        $this->assertSame($this->customer('Carlos')->id, $full->customer_id);
        $this->assertTrue($full->customer_unsure);
        $this->assertSame(1, Customer::withoutGlobalScope('tenant')->count());
    }

    public function test_merging_moves_the_bookings_and_the_nickname_goes_straight_there_next_time(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);

        $this->book($tenant, $service, 'Carlos Mendes', '09:00');
        $this->book($tenant, $service, 'Pedro Mendes', '09:30');
        $nickname = $this->book($tenant, $service, 'Pedrinho', '10:00');

        $pedrinho = $this->customer('Pedrinho');
        $pedro = $this->customer('Pedro Mendes');

        $this->actingAs($owner)->get($this->tenantUrl($tenant, "/painel/clientes/{$this->customer('Carlos Mendes')->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('family.0.name', 'Pedrinho')
                ->where('family.0.new', true)
                ->where('family.0.suggestion.id', $pedro->id));

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/clientes/{$pedrinho->id}/juntar"), ['into' => $pedro->id])
            ->assertRedirect();

        $this->assertSame($pedro->id, $nickname->refresh()->customer_id);
        $this->assertSoftDeleted($pedrinho);
        $this->assertContains('pedrinho', $pedro->refresh()->aliases);

        $next = $this->book($tenant, $service, 'Pedrinho', '10:30');
        $this->assertSame($pedro->id, $next->customer_id);
        $this->assertSame(2, Customer::withoutGlobalScope('tenant')->count());
    }

    public function test_saying_it_is_another_person_clears_the_new_flag(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);

        $this->book($tenant, $service, 'Antonio Reis', '09:00');
        $this->book($tenant, $service, 'Antonio Gabriel', '10:00');
        $gabriel = $this->customer('Antonio Gabriel');

        $this->actingAs($owner)->get($this->tenantUrl($tenant, "/painel/clientes/{$this->customer('Antonio Reis')->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('family.0.suggestion.name', 'Antonio Reis'));

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/clientes/{$gabriel->id}/separado"))->assertRedirect();

        $this->assertNotNull($gabriel->refresh()->reviewed_at);
    }

    public function test_the_owner_says_who_an_unsure_booking_is_for_and_the_name_is_learned(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);

        $this->book($tenant, $service, 'Antonio Reis', '09:00');
        $this->book($tenant, $service, 'Antonio Gabriel', '09:30');
        $unsure = $this->book($tenant, $service, 'Antonio', '10:00');
        $gabriel = $this->customer('Antonio Gabriel');

        $this->actingAs($owner)->getJson($this->tenantUrl($tenant, "/painel/agendamentos/{$unsure->id}/familia"))
            ->assertOk()
            ->assertJsonPath('unsure', true)
            ->assertJsonPath('typed', 'Antonio')
            ->assertJsonCount(2, 'members');

        $this->actingAs($owner)->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$unsure->id}/cliente"), ['customer_id' => $gabriel->id])
            ->assertRedirect();

        $unsure->refresh();
        $this->assertSame($gabriel->id, $unsure->customer_id);
        $this->assertSame('Antonio Gabriel', $unsure->customer_name);
        $this->assertFalse($unsure->customer_unsure);
        $this->assertContains('antonio', $gabriel->refresh()->aliases);

        $next = $this->book($tenant, $service, 'Antonio', '10:30');
        $this->assertSame($gabriel->id, $next->customer_id);
        $this->assertFalse($next->customer_unsure);
    }

    public function test_an_unsure_booking_can_become_a_new_person(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);

        $this->book($tenant, $service, 'Carlos', '09:00');
        $unsure = $this->book($tenant, $service, 'Carlos Eduardo', '10:00');

        $this->actingAs($owner)->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$unsure->id}/cliente"), ['new' => true])
            ->assertRedirect();

        $eduardo = $this->customer('Carlos Eduardo');
        $this->assertSame($this->customer('Carlos')->id, $eduardo->guardian_id);
        $this->assertSame($eduardo->id, $unsure->refresh()->customer_id);
    }

    public function test_nobody_moves_a_booking_to_someone_outside_the_family_or_the_business(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);
        $other = $this->makeTenant(['slug' => 'outra']);
        $stranger = Customer::withoutGlobalScope('tenant')->create(['tenant_id' => $other->id, 'phone' => '11911112222', 'name' => 'Outro Negócio']);

        $booking = $this->book($tenant, $service, 'Carlos Mendes', '09:00');
        $this->book($tenant, $service, 'Outra Família', '09:30', '(11) 97777-6666');
        $neighbor = $this->customer('Outra Família');

        $this->actingAs($owner)->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$booking->id}/cliente"), ['customer_id' => $stranger->id])
            ->assertNotFound();
        $this->actingAs($owner)->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$booking->id}/cliente"), ['customer_id' => $neighbor->id])
            ->assertNotFound();
        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/clientes/{$this->customer('Carlos Mendes')->id}/juntar"), ['into' => $neighbor->id])
            ->assertNotFound();

        $this->assertSame($this->customer('Carlos Mendes')->id, $booking->refresh()->customer_id);
    }

    public function test_the_public_pages_never_show_the_family(): void
    {
        [$tenant, $service] = $this->shop();

        $this->book($tenant, $service, 'Carlos Mendes', '09:00');
        $son = $this->book($tenant, $service, 'Pedro Mendes', '10:00');

        $this->get($this->tenantUrl($tenant, "/agendamento/{$son->code}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('appointment.customer_id')
                ->missing('appointment.customer_unsure')
                ->missing('family'));

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertOk()
            ->assertDontSee('Carlos Mendes')
            ->assertDontSee('Pedro Mendes');
    }

    public function test_the_panel_booking_finds_the_family_by_phone(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);

        $this->book($tenant, $service, 'Carlos Mendes', '09:00');
        $this->book($tenant, $service, 'Pedro Mendes', '10:00');

        $this->actingAs($owner)->getJson($this->tenantUrl($tenant, '/painel/agendamentos/familia?telefone=11987654321'))
            ->assertOk()
            ->assertJsonPath('members.0.name', 'Carlos Mendes')
            ->assertJsonPath('members.0.holder', true)
            ->assertJsonPath('members.1.name', 'Pedro Mendes');

        $this->actingAs($owner)->getJson($this->tenantUrl($tenant, '/painel/agendamentos/familia?telefone=11900000000'))
            ->assertOk()
            ->assertJsonCount(0, 'members');
    }

    public function test_the_list_groups_the_family_and_search_finds_the_dependent(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);

        $this->book($tenant, $service, 'Carlos Mendes', '09:00');
        $this->book($tenant, $service, 'Pedro Mendes', '10:00');

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/clientes'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers', 1)
                ->where('customers.0.name', 'Carlos Mendes')
                ->where('customers.0.family.0.name', 'Pedro Mendes'));

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/clientes?search=Pedro'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers', 1)
                ->where('customers.0.name', 'Pedro Mendes')
                ->where('customers.0.guardian.name', 'Carlos Mendes')
                ->where('customers.0.phone', '(11) 98765-4321'));
    }

    public function test_removing_the_holder_takes_the_family_and_the_purge_anonymizes_everyone(): void
    {
        [$tenant, $service] = $this->shop();
        $owner = $this->makeOwner($tenant);

        $this->book($tenant, $service, 'Carlos Mendes', '09:00');
        $son = $this->book($tenant, $service, 'Pedro Mendes', '10:00');
        $carlos = $this->customer('Carlos Mendes');
        $pedro = $this->customer('Pedro Mendes');

        $this->actingAs($owner)->delete($this->tenantUrl($tenant, "/painel/clientes/{$carlos->id}"))->assertRedirect();

        $this->assertSoftDeleted($carlos);
        $this->assertSoftDeleted($pedro);

        $this->travel(91)->days();
        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertSame(Customer::REMOVED_NAME, $son->refresh()->customer_name);
        $this->assertSame(0, Customer::withoutGlobalScope('tenant')->withTrashed()->count());
    }
}
