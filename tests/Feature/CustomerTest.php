<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\RecurrenceFrequency;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class CustomerTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function book(Tenant $tenant, string $phone, string $name = 'Juliana Alves', array $extra = []): void
    {
        static $hour = 9;

        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), array_merge([
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => sprintf('%02d:00', $hour++ % 9 + 9),
            'customer_name' => $name,
            'customer_phone' => $phone,
        ], $extra))->assertRedirect()->assertSessionHasNoErrors();
    }

    protected function customers(?Tenant $tenant = null)
    {
        return Customer::withoutGlobalScope('tenant')->withTrashed()
            ->when($tenant, fn ($query) => $query->where('tenant_id', $tenant->id));
    }

    protected function visit(Tenant $tenant, Customer $customer, int $daysAgo, AppointmentStatus $status = AppointmentStatus::Concluido, float $price = 50): Appointment
    {
        return Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'service_id' => $this->makeService($tenant)->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'scheduled_date' => now($tenant->timezone)->subDays($daysAgo)->toDateString(),
            'status' => $status,
            'price' => $price,
        ]);
    }

    public function test_the_same_phone_in_two_businesses_is_two_customers(): void
    {
        $barbershop = $this->makeTenant(['slug' => 'barbearia']);
        $salon = $this->makeTenant(['slug' => 'salao']);

        $this->book($barbershop, '(67) 99999-0001');
        $this->book($salon, '(67) 99999-0001');

        $this->assertSame(2, $this->customers()->count());
        $this->assertSame(1, $this->customers($barbershop)->count());
        $this->assertSame(1, $this->customers($salon)->count());
    }

    public function test_with_and_without_mask_is_one_customer(): void
    {
        $tenant = $this->makeTenant();

        $this->book($tenant, '(67) 99999-0001');
        $this->book($tenant, '67999990001');
        $this->book($tenant, '+55 67 99999-0001');

        $this->assertSame(1, $this->customers()->count());
        $this->assertSame('67999990001', $this->customers()->first()->phone);
        $this->assertSame(
            [$this->customers()->first()->id],
            Appointment::withoutGlobalScope('tenant')->pluck('customer_id')->unique()->values()->all()
        );
        $this->assertSame(3, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_old_mobile_without_the_ninth_digit_is_the_same_customer(): void
    {
        $tenant = $this->makeTenant();

        $this->book($tenant, '(67) 9999-0002');
        $this->book($tenant, '(67) 99999-0002');

        $this->assertSame(1, $this->customers()->count());
        $this->assertSame('67999990002', $this->customers()->first()->phone);
    }

    public function test_a_ten_digit_landline_stays_separate_and_without_the_nine(): void
    {
        $tenant = $this->makeTenant();

        $this->book($tenant, '(11) 3333-1010');
        $this->book($tenant, '(11) 93333-1010');

        $this->assertSame(2, $this->customers()->count());
        $this->assertTrue($this->customers()->where('phone', '1133331010')->exists());
    }

    public function test_public_booking_links_the_customer(): void
    {
        $tenant = $this->makeTenant();

        $this->book($tenant, '(67) 99999-0001', 'Juliana Alves', ['customer_email' => 'ju@exemplo.com']);

        $appointment = Appointment::withoutGlobalScope('tenant')->firstOrFail();
        $customer = $this->customers()->firstOrFail();

        $this->assertSame($customer->id, $appointment->customer_id);
        $this->assertSame('Juliana Alves', $customer->name);
        $this->assertSame('ju@exemplo.com', $customer->email);
        $this->assertSame('(67) 99999-0001', $appointment->customer_phone);
    }

    public function test_public_order_links_the_customer(): void
    {
        $tenant = $this->makeTenant(['mode' => TenantMode::Produtos, 'orders_per_window' => 6]);
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);

        $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $cookie->id, 'quantity' => 2]],
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Retirada->value,
            'customer_name' => 'Juliana Prado',
            'customer_phone' => '(67) 99999-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = Appointment::withoutGlobalScope('tenant')->firstOrFail();

        $this->assertNotNull($order->customer_id);
        $this->assertSame('67999990001', $this->customers()->find($order->customer_id)->phone);
    }

    public function test_panel_booking_links_the_customer(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Cliente do Balcão',
                'customer_phone' => '(67) 99999-0001',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNotNull(Appointment::withoutGlobalScope('tenant')->firstOrFail()->customer_id);
    }

    public function test_recurrence_links_the_series_and_every_appointment(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Cliente Fixo',
                'customer_phone' => '(67) 99999-0001',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 4,
            ])
            ->assertSessionHasNoErrors();

        $customer = $this->customers()->firstOrFail();
        $series = AppointmentSeries::withoutGlobalScope('tenant')->firstOrFail();

        $this->assertSame($customer->id, $series->customer_id);
        $this->assertSame(4, Appointment::withoutGlobalScope('tenant')->where('customer_id', $customer->id)->count());
    }

    public function test_the_name_of_an_existing_customer_is_not_overwritten(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->id,
            'phone' => '67999990001',
            'name' => 'Juliana Alves',
            'email' => null,
        ]);

        $this->book($tenant, '(67) 99999-0001', 'Ju', ['customer_email' => 'ju@exemplo.com']);
        $this->book($tenant, '(67) 99999-0001', 'Ju', ['customer_email' => 'outro@exemplo.com']);

        $customer->refresh();

        $this->assertSame('Juliana Alves', $customer->name);
        $this->assertSame('ju@exemplo.com', $customer->email);
        $this->assertSame(1, $this->customers()->count());
    }

    public function test_a_removed_customer_is_restored_with_the_new_data(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->id,
            'phone' => '67999990001',
            'name' => 'Nome Antigo',
            'email' => 'antigo@exemplo.com',
            'notes' => 'anotação antiga',
        ]);
        $customer->delete();

        $this->book($tenant, '(67) 99999-0001', 'Nome Novo', ['customer_email' => 'novo@exemplo.com']);

        $customer->refresh();

        $this->assertFalse($customer->trashed());
        $this->assertSame('Nome Novo', $customer->name);
        $this->assertSame('novo@exemplo.com', $customer->email);
        $this->assertNull($customer->notes);
        $this->assertSame($customer->id, Appointment::withoutGlobalScope('tenant')->firstOrFail()->customer_id);
    }

    public function test_the_public_pages_never_show_customer_data(): void
    {
        $tenant = $this->makeTenant();
        Customer::factory()->create([
            'tenant_id' => $tenant->id,
            'phone' => '67999990001',
            'name' => 'Juliana Alves Secreta',
            'email' => 'secreta@exemplo.com',
            'notes' => 'nota secreta',
        ]);

        $this->book($tenant, '(67) 99999-0001', 'Estranho');

        $appointment = Appointment::withoutGlobalScope('tenant')->firstOrFail();
        $response = $this->get($this->tenantUrl($tenant, "/agendamento/{$appointment->code}"));

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('appointment.customer_name', 'Estranho')
                ->missing('appointment.customer_id')
                ->missing('appointment.customer')
                ->missing('customer'));

        $body = $response->getContent();

        $this->assertStringNotContainsString('Secreta', $body);
        $this->assertStringNotContainsString('secreta@exemplo.com', $body);
        $this->assertStringNotContainsString('nota secreta', $body);

        $home = $this->get($this->tenantUrl($tenant))->getContent();

        $this->assertStringNotContainsString('Secreta', $home);
    }

    public function test_staff_gets_403_on_the_customer_screens(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
        $staff = User::factory()->staffOf($tenant)->create();

        $this->actingAs($staff);

        $this->get($this->tenantUrl($tenant, '/painel/clientes'))->assertForbidden();
        $this->get($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"))->assertForbidden();
        $this->get($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}/editar"))->assertForbidden();
        $this->put($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"), ['name' => 'X', 'phone' => '67999990001'])->assertForbidden();
        $this->delete($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"))->assertForbidden();

        $this->assertFalse($customer->fresh()->trashed());
    }

    public function test_a_customer_of_another_business_is_404(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);
        $other = $this->makeTenant(['slug' => 'salao']);
        $foreign = Customer::factory()->create(['tenant_id' => $other->id, 'name' => 'De Outro']);

        $this->actingAs($this->makeOwner($tenant));

        $this->get($this->tenantUrl($tenant, "/painel/clientes/{$foreign->id}"))->assertNotFound();
        $this->get($this->tenantUrl($tenant, "/painel/clientes/{$foreign->id}/editar"))->assertNotFound();
        $this->put($this->tenantUrl($tenant, "/painel/clientes/{$foreign->id}"), ['name' => 'Roubado', 'phone' => '67999990001'])->assertNotFound();
        $this->delete($this->tenantUrl($tenant, "/painel/clientes/{$foreign->id}"))->assertNotFound();

        $this->assertSame('De Outro', $foreign->fresh()->name);
        $this->assertFalse($foreign->fresh()->trashed());
    }

    public function test_the_list_only_shows_this_business(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);
        $other = $this->makeTenant(['slug' => 'salao']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Daqui']);
        Customer::factory()->create(['tenant_id' => $other->id, 'name' => 'De Lá']);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/clientes'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Customers/Index')
                ->has('customers', 1)
                ->where('customers.0.name', 'Daqui'));
    }

    public static function phoneSearches(): array
    {
        return [
            'trecho' => ['99999'],
            'com DDD e máscara' => ['(67) 99999'],
            'número antigo sem o 9' => ['(67) 9999-0001'],
            'completo' => ['67999990001'],
            'nome' => ['juliana'],
        ];
    }

    #[DataProvider('phoneSearches')]
    public function test_search_finds_by_name_or_any_form_of_the_phone(string $term): void
    {
        $tenant = $this->makeTenant();
        Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '67999990001', 'name' => 'Juliana Alves']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '11988112233', 'name' => 'Marina']);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/clientes?search='.urlencode($term)))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers', 1)
                ->where('customers.0.name', 'Juliana Alves')
                ->where('customers.0.phone', '(67) 99999-0001'));
    }

    public function test_inactive_filter_shows_who_disappeared(): void
    {
        $tenant = $this->makeTenant();
        $gone = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Sumiu', 'phone' => '67999990001']);
        $longGone = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Sumiu Faz Tempo']);
        $booked = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Já Marcou']);
        $regular = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Frequente']);
        $cancelled = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Só Cancelou Recentemente']);

        $this->visit($tenant, $gone, 70);
        $this->visit($tenant, $longGone, 200);
        $this->visit($tenant, $booked, 70);
        $this->visit($tenant, $booked, -5, AppointmentStatus::Confirmado);
        $this->visit($tenant, $regular, 10);
        $this->visit($tenant, $cancelled, 80);
        $this->visit($tenant, $cancelled, 3, AppointmentStatus::Cancelado);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/clientes?inactive=60'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers', 3)
                ->where('customers.0.name', 'Sumiu')
                ->where('customers.1.name', 'Só Cancelou Recentemente')
                ->where('customers.2.name', 'Sumiu Faz Tempo')
                ->where('customers.0.last_visit', now($tenant->timezone)->subDays(70)->format('d/m/Y'))
                ->where('customers.0.whatsapp_url', fn ($url) => str_starts_with($url, 'https://wa.me/5567999990001?text=')));
    }

    public function test_the_owner_sees_the_customer_notes_at_the_appointment_and_staff_does_not(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'notes' => 'Alergia a cola']);
        $this->visit($tenant, $customer, 0, AppointmentStatus::Confirmado);
        $staff = User::factory()->staffOf($tenant)->create();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('appointments.0.customer_notes', 'Alergia a cola'));

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('appointments.0.customer_notes', null));
    }

    public function test_the_inactive_period_is_chosen_by_the_owner_within_limits(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Manutenção Atrasada']);
        $this->visit($tenant, $customer, 22);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/clientes?inactive=20'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers', 1)
                ->where('filters.inactive', 20));

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/clientes?inactive=25'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('customers', 0));

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/clientes?inactive=3'))->assertSessionHasErrors('inactive');
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/clientes?inactive=400'))->assertSessionHasErrors('inactive');
    }

    public function test_detail_shows_history_and_the_money_that_came_in(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Juliana Alves']);

        $this->visit($tenant, $customer, 100, AppointmentStatus::Concluido, 80);
        $this->visit($tenant, $customer, 30, AppointmentStatus::Concluido, 50);
        $this->visit($tenant, $customer, 20, AppointmentStatus::Confirmado, 999);
        $this->visit($tenant, $customer, 10, AppointmentStatus::Cancelado, 70);
        $this->visit($tenant, $customer, -7, AppointmentStatus::Pendente, 60);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Customers/Show')
                ->where('summary.spent', 130)
                ->where('summary.visits', 3)
                ->where('summary.cancellations', 1)
                ->where('summary.upcoming', 1)
                ->where('summary.first_visit', now($tenant->timezone)->subDays(100)->format('d/m/Y'))
                ->where('summary.last_visit', now($tenant->timezone)->subDays(20)->format('d/m/Y'))
                ->has('history', 5));
    }

    public function test_owner_edits_the_customer_and_old_appointments_keep_their_snapshot(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '67999990001', 'name' => 'Ju']);
        $appointment = $this->visit($tenant, $customer, 10);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"), [
                'name' => 'Juliana Alves',
                'phone' => '(67) 9999-0002',
                'email' => 'ju@exemplo.com',
                'notes' => 'Prefere de manhã',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"));

        $customer->refresh();

        $this->assertSame('Juliana Alves', $customer->name);
        $this->assertSame('67999990002', $customer->phone);
        $this->assertSame('Prefere de manhã', $customer->notes);
        $this->assertSame('(67) 99999-0001', $appointment->fresh()->customer_phone);
    }

    public function test_changing_to_a_phone_of_another_customer_is_refused_with_a_message(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '67999990001']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '67999990002']);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"), [
                'name' => 'Juliana',
                'phone' => '(67) 9999-0002',
            ])
            ->assertSessionHasErrors([
                'phone' => 'Outro cliente deste negócio já usa este telefone (ou usou e foi removido há menos de 90 dias).',
            ]);
    }

    public function test_a_removed_customer_still_holds_the_phone_without_500(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '67999990001']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '11988112233'])->delete();

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"), [
                'name' => 'Juliana',
                'phone' => '(11) 98811-2233',
            ])
            ->assertSessionHasErrors('phone');
    }

    public function test_the_same_phone_in_another_business_is_accepted_on_edit(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone' => '67999990001']);
        Customer::factory()->create(['tenant_id' => $this->makeTenant(['slug' => 'salao'])->id, 'phone' => '11988112233']);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"), [
                'name' => 'Juliana',
                'phone' => '(11) 98811-2233',
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_owner_removes_a_customer(): void
    {
        $tenant = $this->makeTenant();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->delete($this->tenantUrl($tenant, "/painel/clientes/{$customer->id}"))
            ->assertRedirect($this->tenantUrl($tenant, '/painel/clientes'));

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }
}
