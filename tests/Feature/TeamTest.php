<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Events\AppointmentCreated;
use App\Models\Appointment;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\PushSubscription;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\WebPushService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class TeamTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function barbershop(): array
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos']);
        $rodrigo = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rodrigo']);

        return [$tenant, $marcos, $rodrigo];
    }

    protected function appointmentFor(Tenant $tenant, ?Professional $professional, array $attributes = []): Appointment
    {
        return Appointment::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'professional_id' => $professional?->id,
            'scheduled_date' => now($tenant->timezone)->toDateString(),
        ], $attributes));
    }

    protected function planAllowing(Tenant $tenant, ?int $people): void
    {
        $plan = Plan::create([
            'name' => 'Profissional',
            'slug' => 'profissional-'.$tenant->id,
            'price' => 149,
            'commission' => 30,
            'max_professionals' => $people,
            'max_locations' => null,
            'active' => true,
        ]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'price' => 149,
            'commission' => 30,
            'status' => SubscriptionStatus::Ativa,
            'started_on' => now()->toDateString(),
        ]);
    }

    public static function ownerScreens(): array
    {
        return [
            'serviços' => ['get', '/painel/servicos'],
            'novo serviço' => ['get', '/painel/servicos/novo'],
            'profissionais' => ['get', '/painel/profissionais'],
            'locais' => ['get', '/painel/locais'],
            'a receber' => ['get', '/painel/cobrancas'],
            'férias e bloqueios' => ['get', '/painel/bloqueios'],
            'relatórios' => ['get', '/painel/relatorios'],
            'avaliações' => ['get', '/painel/avaliacoes'],
            'configurações' => ['get', '/painel/configuracoes'],
            'salvar configurações' => ['put', '/painel/configuracoes'],
            'equipe' => ['get', '/painel/equipe'],
            'nova pessoa na equipe' => ['get', '/painel/equipe/novo'],
            'criar acesso' => ['post', '/painel/equipe'],
        ];
    }

    #[DataProvider('ownerScreens')]
    public function test_staff_gets_403_on_every_owner_screen(string $method, string $path): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();

        $this->actingAs($staff)
            ->{$method}($this->tenantUrl($tenant, $path))
            ->assertForbidden();
    }

    public function test_unlinked_staff_also_gets_403_on_owner_screens(): void
    {
        [$tenant] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant)->create();

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/relatorios'))
            ->assertForbidden();
    }

    public function test_staff_cannot_confirm_payment(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();
        $appointment = $this->appointmentFor($tenant, $marcos, ['status' => AppointmentStatus::Concluido]);

        $this->actingAs($staff)
            ->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$appointment->id}/pagamento"), ['payment_method' => 1])
            ->assertForbidden();

        $this->assertNull($appointment->fresh()->paid_at);
    }

    public function test_staff_opens_agenda_appointments_and_own_account(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();

        $this->actingAs($staff);

        $this->get($this->tenantUrl($tenant, '/painel/dashboard'))->assertOk();
        $this->get($this->tenantUrl($tenant, '/painel/agendamentos'))->assertOk();
        $this->get($this->tenantUrl($tenant, '/painel/agendamentos/novo'))->assertOk();
        $this->get($this->tenantUrl($tenant, '/painel/minha-conta'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Panel/Account'));
    }

    public function test_linked_staff_sees_only_own_appointments(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();

        $mine = $this->appointmentFor($tenant, $marcos, ['customer_name' => 'Cliente do Marcos']);
        $this->appointmentFor($tenant, $rodrigo, ['customer_name' => 'Cliente do Rodrigo', 'start_time' => '11:00:00', 'end_time' => '11:30:00']);
        $this->appointmentFor($tenant, null, ['customer_name' => 'Sem profissional', 'start_time' => '12:00:00', 'end_time' => '12:30:00']);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Appointments/Index')
                ->has('appointments', 1)
                ->where('appointments.0.id', $mine->id));
    }

    public function test_linked_staff_dashboard_is_locked_to_own_professional(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();

        $this->appointmentFor($tenant, $marcos, ['start_time' => '10:00:00', 'end_time' => '10:30:00']);
        $this->appointmentFor($tenant, $rodrigo, ['start_time' => '11:00:00', 'end_time' => '11:30:00']);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, "/painel/dashboard?professional={$rodrigo->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Dashboard')
                ->has('professionals', 1)
                ->where('professionals.0.id', $marcos->id)
                ->where('selectedProfessional', $marcos->id)
                ->where('agenda.professional_id', $marcos->id)
                ->where('agenda.total', 1)
                ->where('metrics.today', 1));
    }

    public function test_unlinked_staff_sees_the_whole_agenda(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant)->create();

        $this->appointmentFor($tenant, $marcos);
        $this->appointmentFor($tenant, $rodrigo, ['start_time' => '11:00:00', 'end_time' => '11:30:00']);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('appointments', 2));

        $this->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('professionals', 2));
    }

    public function test_linked_staff_cannot_touch_another_professionals_appointment(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();
        $other = $this->appointmentFor($tenant, $rodrigo);

        $this->actingAs($staff);

        $this->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$other->id}"), [
            'status' => AppointmentStatus::Cancelado->value,
        ])->assertForbidden();

        $this->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$other->id}/reagendar"), [
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '14:00',
        ])->assertForbidden();

        $this->delete($this->tenantUrl($tenant, "/painel/agendamentos/{$other->id}"))->assertForbidden();

        $this->assertSame(AppointmentStatus::Pendente, $other->fresh()->status);
        $this->assertNotNull($other->fresh());
    }

    public function test_linked_staff_can_update_own_appointment(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();
        $mine = $this->appointmentFor($tenant, $marcos);

        $this->actingAs($staff)
            ->patch($this->tenantUrl($tenant, "/painel/agendamentos/{$mine->id}"), [
                'status' => AppointmentStatus::Confirmado->value,
            ])
            ->assertRedirect();

        $this->assertSame(AppointmentStatus::Confirmado, $mine->fresh()->status);
    }

    public function test_linked_staff_always_books_on_own_agenda(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $service = $this->makeService($tenant);
        $staff = User::factory()->staffOf($tenant, $marcos)->create();

        $this->actingAs($staff)
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'professional_id' => $rodrigo->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Cliente Novo',
                'customer_phone' => '(11) 99999-0000',
                'frequency' => 1,
                'occurrences' => 1,
            ])
            ->assertRedirect();

        $appointment = Appointment::withoutGlobalScope('tenant')->where('customer_name', 'Cliente Novo')->firstOrFail();

        $this->assertSame($marcos->id, $appointment->professional_id);
    }

    public function test_owner_creates_a_staff_login_linked_to_a_professional(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Marcos Barbeiro',
                'email' => 'marcos@exemplo.com',
                'phone' => '(67) 99999-0001',
                'password' => 'senha-forte-123',
                'professional_id' => $marcos->id,
                'active' => true,
            ])
            ->assertRedirect($this->tenantUrl($tenant, '/painel/equipe'))
            ->assertSessionHasNoErrors();

        $member = User::where('email', 'marcos@exemplo.com')->firstOrFail();

        $this->assertSame(UserRole::Funcionario, $member->role);
        $this->assertSame($tenant->id, $member->tenant_id);
        $this->assertSame($marcos->id, $member->professional_id);
        $this->assertSame('67999990001', $member->phone);
        $this->assertTrue(Hash::check('senha-forte-123', $member->password));

        $this->get($this->tenantUrl($tenant, '/painel/equipe'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Team/Index')
                ->has('members', 1)
                ->where('members.0.professional.id', $marcos->id));
    }

    public function test_team_list_does_not_include_the_owner(): void
    {
        [$tenant] = $this->barbershop();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/equipe'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('members', 0));

        $this->get($this->tenantUrl($tenant, "/painel/equipe/{$owner->id}/editar"))->assertNotFound();
    }

    public function test_email_used_by_another_business_is_refused_with_a_message(): void
    {
        [$tenant] = $this->barbershop();
        $other = $this->makeTenant(['slug' => 'manicure']);
        User::factory()->staffOf($other)->create(['email' => 'repetido@exemplo.com']);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Fulano',
                'email' => 'repetido@exemplo.com',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors([
                'email' => 'Este e-mail já é usado por outro acesso do Marcaí. Use outro e-mail ou entre só pelo telefone.',
            ]);

        $this->assertSame(1, User::where('email', 'repetido@exemplo.com')->count());
    }

    public function test_phone_used_by_another_business_is_refused_with_a_message(): void
    {
        [$tenant] = $this->barbershop();
        $other = $this->makeTenant(['slug' => 'manicure']);
        User::factory()->staffOf($other)->create(['phone' => '67999990001']);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Fulano',
                'phone' => '(67) 99999-0001',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors([
                'phone' => 'Este telefone já é usado por outro acesso do Marcaí. Use outro telefone ou entre só pelo e-mail.',
            ]);

        $this->assertSame(1, User::where('phone', '67999990001')->count());
    }

    public function test_email_or_phone_is_required(): void
    {
        [$tenant] = $this->barbershop();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Fulano',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors(['email' => 'Informe o e-mail ou o telefone de acesso.']);
    }

    public function test_updating_keeps_own_email_and_phone_and_blank_password(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $member = User::factory()->staffOf($tenant, $marcos)->create([
            'email' => 'marcos@exemplo.com',
            'phone' => '67999990001',
            'password' => 'senha-antiga-123',
        ]);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/equipe/{$member->id}"), [
                'name' => 'Marcos Renomeado',
                'email' => 'marcos@exemplo.com',
                'phone' => '(67) 99999-0001',
                'password' => '',
                'professional_id' => $marcos->id,
                'active' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $member->refresh();

        $this->assertSame('Marcos Renomeado', $member->name);
        $this->assertTrue(Hash::check('senha-antiga-123', $member->password));
    }

    public function test_owner_can_reset_the_staff_password(): void
    {
        [$tenant] = $this->barbershop();
        $member = User::factory()->staffOf($tenant)->create(['email' => 'recepcao@exemplo.com']);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/equipe/{$member->id}"), [
                'name' => $member->name,
                'email' => 'recepcao@exemplo.com',
                'password' => 'senha-nova-123',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('senha-nova-123', $member->fresh()->password));
    }

    public function test_owner_cannot_edit_staff_from_another_tenant(): void
    {
        [$tenant] = $this->barbershop();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $foreign = User::factory()->staffOf($other)->create();

        $this->actingAs($this->makeOwner($tenant));

        $this->get($this->tenantUrl($tenant, "/painel/equipe/{$foreign->id}/editar"))->assertNotFound();
        $this->patch($this->tenantUrl($tenant, "/painel/equipe/{$foreign->id}/toggle"))->assertNotFound();

        $this->assertTrue($foreign->fresh()->active);
    }

    public function test_professional_from_another_tenant_is_refused(): void
    {
        [$tenant] = $this->barbershop();
        $other = $this->makeTenant(['slug' => 'manicure']);
        $foreign = Professional::factory()->create(['tenant_id' => $other->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Fulano',
                'email' => 'fulano@exemplo.com',
                'password' => 'senha-forte-123',
                'professional_id' => $foreign->id,
            ])
            ->assertSessionHasErrors('professional_id');
    }

    public function test_staff_logs_in_by_phone_through_the_real_login(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create([
            'phone' => '67999990001',
            'password' => 'senha-do-marcos',
        ]);

        $this->post($this->tenantUrl($tenant, '/login'), [
            'login' => '(67) 99999-0001',
            'password' => 'senha-do-marcos',
        ])->assertRedirect(route('panel.dashboard'));

        $this->assertAuthenticatedAs($staff);

        $this->get($this->tenantUrl($tenant, '/painel/dashboard'))->assertOk();
        $this->get($this->tenantUrl($tenant, '/painel/configuracoes'))->assertForbidden();
    }

    public function test_staff_logs_in_by_email_through_the_real_login(): void
    {
        [$tenant] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant)->create([
            'email' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ]);

        $this->post($this->tenantUrl($tenant, '/login'), [
            'login' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($staff);
    }

    public function test_staff_cannot_log_into_another_business(): void
    {
        [$tenant] = $this->barbershop();
        $other = $this->makeTenant(['slug' => 'manicure']);
        User::factory()->staffOf($tenant)->create([
            'email' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ]);

        $this->post($this->tenantUrl($other, '/login'), [
            'login' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ])->assertSessionHasErrors(['login' => 'Este acesso não pertence a esta agenda.']);

        $this->assertGuest();
    }

    public function test_staff_cannot_log_into_the_central_domain(): void
    {
        [$tenant] = $this->barbershop();
        User::factory()->staffOf($tenant)->create([
            'email' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ]);

        $this->post('http://localhost/login', [
            'login' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_deactivated_staff_is_locked_out(): void
    {
        [$tenant] = $this->barbershop();
        $owner = $this->makeOwner($tenant);
        $staff = User::factory()->staffOf($tenant)->create([
            'email' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ]);

        $this->actingAs($owner)
            ->patch($this->tenantUrl($tenant, "/painel/equipe/{$staff->id}/toggle"))
            ->assertRedirect();

        $this->assertFalse($staff->fresh()->active);

        $this->actingAs($staff->fresh())
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertForbidden();

        auth()->logout();

        $this->post($this->tenantUrl($tenant, '/login'), [
            'login' => 'recepcao@exemplo.com',
            'password' => 'senha-da-recepcao',
        ])->assertSessionHasErrors(['login' => 'Este acesso está inativo.']);
    }

    public function test_staff_changes_own_password(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create(['password' => 'senha-antiga-123']);

        $this->actingAs($staff)
            ->put($this->tenantUrl($tenant, '/painel/minha-conta/senha'), [
                'current_password' => 'senha-antiga-123',
                'password' => 'senha-nova-456',
                'password_confirmation' => 'senha-nova-456',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('senha-nova-456', $staff->fresh()->password));
    }

    public function test_menu_data_tells_the_layout_who_is_staff(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $staff = User::factory()->staffOf($tenant, $marcos)->create();

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user.is_staff', true)
                ->where('auth.user.professional_id', $marcos->id));
    }

    public function test_appointment_is_broadcast_on_the_professional_channel_too(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $appointment = $this->appointmentFor($tenant, $marcos);

        $names = collect((new AppointmentCreated($appointment))->broadcastOn())->pluck('name')->all();

        $this->assertSame([
            "private-tenant.{$tenant->id}.appointments",
            "private-tenant.{$tenant->id}.professional.{$marcos->id}.appointments",
        ], $names);
    }

    public function test_channel_authorization_follows_the_agenda_scope(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $owner = $this->makeOwner($tenant);
        $linked = User::factory()->staffOf($tenant, $marcos)->create();
        $reception = User::factory()->staffOf($tenant)->create();

        app(TenantContext::class)->set($tenant);

        $channels = Broadcast::driver()->getChannels();
        $whole = $channels['tenant.{tenantId}.appointments'];
        $personal = $channels['tenant.{tenantId}.professional.{professionalId}.appointments'];

        $this->assertTrue($whole($owner, $tenant->id));
        $this->assertTrue($whole($reception, $tenant->id));
        $this->assertFalse($whole($linked, $tenant->id));

        $this->assertTrue($personal($linked, $tenant->id, $marcos->id));
        $this->assertFalse($personal($linked, $tenant->id, $rodrigo->id));
    }

    public function test_push_reaches_only_who_sees_that_agenda(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $owner = $this->makeOwner($tenant);
        $marcosLogin = User::factory()->staffOf($tenant, $marcos)->create();
        $rodrigoLogin = User::factory()->staffOf($tenant, $rodrigo)->create();
        $reception = User::factory()->staffOf($tenant)->create();

        foreach ([$owner, $marcosLogin, $rodrigoLogin, $reception] as $user) {
            PushSubscription::create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'endpoint' => 'https://push.exemplo.com/'.$user->id,
                'public_key' => 'chave',
                'auth_token' => 'token',
            ]);
        }

        $push = new class extends WebPushService
        {
            public array $sentTo = [];

            public function send(Collection $subscriptions, array $payload): int
            {
                $this->sentTo = $subscriptions->pluck('user_id')->sort()->values()->all();

                return $subscriptions->count();
            }
        };

        $push->sendToAgenda($tenant, $marcos->id, ['title' => 'Novo agendamento']);
        $this->assertSame(collect([$owner->id, $marcosLogin->id, $reception->id])->sort()->values()->all(), $push->sentTo);

        $push->sendToOwners($tenant, ['title' => 'A receber']);
        $this->assertSame([$owner->id], $push->sentTo);
    }

    public function test_login_of_a_professional_uses_the_professional_seat(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $this->planAllowing($tenant, 2);
        User::factory()->staffOf($tenant, $marcos)->create();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Rodrigo',
                'email' => 'rodrigo@exemplo.com',
                'password' => 'senha-forte-123',
                'professional_id' => $rodrigo->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, User::where('role', UserRole::Funcionario->value)->count());
    }

    public function test_a_professional_cannot_have_two_logins(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        User::factory()->staffOf($tenant, $marcos)->create();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Marcos de novo',
                'email' => 'marcos2@exemplo.com',
                'password' => 'senha-forte-123',
                'professional_id' => $marcos->id,
            ])
            ->assertSessionHasErrors([
                'professional_id' => 'Este profissional já tem um acesso. Edite o acesso dele em vez de criar outro.',
            ]);

        $this->assertSame(1, User::where('professional_id', $marcos->id)->count());
    }

    public function test_editing_a_login_keeps_its_own_professional(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $member = User::factory()->staffOf($tenant, $marcos)->create(['email' => 'marcos@exemplo.com']);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/equipe/{$member->id}"), [
                'name' => 'Marcos Barbeiro',
                'email' => 'marcos@exemplo.com',
                'professional_id' => $marcos->id,
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_login_without_professional_takes_a_seat(): void
    {
        [$tenant] = $this->barbershop();
        $this->planAllowing($tenant, 2);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Recepção',
                'email' => 'recepcao@exemplo.com',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors([
                'name' => 'O plano Profissional permite até 2 pessoa(s), somando profissionais e acessos sem profissional. Ligue este acesso a um profissional, que já tem vaga, ou fale com o administrador sobre a troca de plano.',
            ]);

        $this->assertSame(0, User::where('role', UserRole::Funcionario->value)->count());
    }

    public function test_reception_login_counts_when_adding_a_professional(): void
    {
        [$tenant] = $this->barbershop();
        $this->planAllowing($tenant, 3);
        User::factory()->staffOf($tenant)->create();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Terceiro barbeiro',
                'color' => '#0D9488',
                'active' => true,
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(2, Professional::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count());
    }

    public function test_unlinking_a_login_when_the_plan_is_full_is_refused(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $this->planAllowing($tenant, 2);
        $member = User::factory()->staffOf($tenant, $marcos)->create(['email' => 'marcos@exemplo.com']);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/equipe/{$member->id}"), [
                'name' => 'Marcos',
                'email' => 'marcos@exemplo.com',
                'professional_id' => null,
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame($marcos->id, $member->fresh()->professional_id);
    }

    public function test_editing_an_existing_reception_login_is_allowed_when_full(): void
    {
        [$tenant] = $this->barbershop();
        $this->planAllowing($tenant, 3);
        $member = User::factory()->staffOf($tenant)->create(['email' => 'recepcao@exemplo.com', 'active' => false]);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, "/painel/equipe/{$member->id}"), [
                'name' => 'Recepção nova',
                'email' => 'nova@exemplo.com',
                'active' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($member->fresh()->active);
    }

    public function test_staff_of_another_business_does_not_count_for_the_limit(): void
    {
        [$tenant] = $this->barbershop();
        $this->planAllowing($tenant, 3);
        User::factory()->staffOf($this->makeTenant(['slug' => 'manicure']))->create();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Recepção',
                'email' => 'recepcao@exemplo.com',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_team_screen_counts_people_not_logins(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $this->planAllowing($tenant, 5);
        User::factory()->staffOf($tenant, $marcos)->create();
        User::factory()->staffOf($tenant)->create();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/equipe'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quota.used', 3)
                ->where('quota.professionals', 2)
                ->where('quota.reception', 1)
                ->where('quota.limit', 5)
                ->where('quota.remaining', 2));
    }

    public function test_professional_options_show_who_already_has_a_login(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $member = User::factory()->staffOf($tenant, $marcos)->create();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/equipe/novo'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('professionals', fn ($options) => collect($options)->firstWhere('id', $marcos->id)['login_id'] === $member->id
                    && collect($options)->firstWhere('id', $rodrigo->id)['login_id'] === null));
    }

    public function test_business_without_plan_has_no_staff_limit(): void
    {
        [$tenant] = $this->barbershop();
        User::factory()->count(3)->staffOf($tenant)->create();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Mais uma recepção',
                'email' => 'mais@exemplo.com',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasNoErrors();
    }
}
