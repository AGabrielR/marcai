<?php

namespace Tests\Feature;

use App\Enums\AnnouncementAudience;
use App\Enums\TenantMode;
use App\Enums\UserRole;
use App\Events\AnnouncementPublished;
use App\Listeners\SendAnnouncementPush;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\Partner;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\WebPushService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class AnnouncementTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function seller(): User
    {
        $partner = Partner::create(['name' => 'Parceria', 'slug' => 'parceria', 'active' => true]);

        return User::factory()->create([
            'role' => UserRole::Vendedor,
            'tenant_id' => null,
            'partner_id' => $partner->id,
            'active' => true,
        ]);
    }

    protected function teamPost(Tenant $tenant, User $owner, array $data = [])
    {
        return $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/comunicados'), array_merge([
            'title' => 'Sábado abrimos às 8h',
            'body' => "Pessoal,\nsábado abrimos mais cedo.",
            'audience' => AnnouncementAudience::TodaEquipe->value,
        ], $data));
    }

    protected function platformPost(array $data = [])
    {
        return $this->actingAs($this->admin())->post('http://localhost/admin/comunicados', array_merge([
            'title' => 'Lançamos a tela de Clientes',
            'body' => 'Agora dá para ver quem sumiu.',
            'audience' => AnnouncementAudience::Donos->value,
        ], $data));
    }

    protected function publishTo(Tenant $tenant, array $users, bool $highlight = false): Announcement
    {
        return app(AnnouncementService::class)->publish($this->makeOwner($tenant, ['email' => uniqid().'@exemplo.com']), $tenant, [
            'title' => 'Recado',
            'body' => 'Corpo do recado',
            'audience' => AnnouncementAudience::Escolhidos->value,
            'user_ids' => array_map(fn (User $user) => $user->id, $users),
            'highlight' => $highlight,
        ]);
    }

    public static function ownerScreens(): array
    {
        return [
            'lista' => ['get', '/painel/comunicados'],
            'novo' => ['get', '/painel/comunicados/novo'],
            'enviar' => ['post', '/painel/comunicados'],
            'detalhe' => ['get', '/painel/comunicados/1'],
            'remover' => ['delete', '/painel/comunicados/1'],
        ];
    }

    #[DataProvider('ownerScreens')]
    public function test_staff_gets_403_on_the_sending_screens(string $method, string $path): void
    {
        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();

        $this->actingAs($staff)->{$method}($this->tenantUrl($tenant, $path))->assertForbidden();
    }

    public function test_seller_gets_403_on_the_platform_screens(): void
    {
        $this->actingAs($this->seller());

        $this->get('http://localhost/admin/comunicados')->assertForbidden();
        $this->get('http://localhost/admin/comunicados/novo')->assertForbidden();
        $this->post('http://localhost/admin/comunicados', ['title' => 'x', 'body' => 'y', 'audience' => 1])->assertForbidden();

        $this->assertSame(0, Announcement::count());
    }

    public function test_owner_sends_to_the_whole_team(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $marcos = User::factory()->staffOf($tenant)->create();
        $rodrigo = User::factory()->staffOf($tenant)->create();
        User::factory()->staffOf($tenant)->create(['active' => false]);
        User::factory()->staffOf($this->makeTenant(['slug' => 'salao']))->create();

        $this->teamPost($tenant, $owner)
            ->assertRedirect($this->tenantUrl($tenant, '/painel/comunicados'))
            ->assertSessionHasNoErrors();

        $announcement = Announcement::firstOrFail();

        $this->assertSame($tenant->id, $announcement->tenant_id);
        $this->assertEqualsCanonicalizing(
            [$marcos->id, $rodrigo->id],
            $announcement->recipients()->pluck('user_id')->all()
        );
    }

    public function test_owner_cannot_reach_staff_of_another_business(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        User::factory()->staffOf($tenant)->create();
        $foreign = User::factory()->staffOf($this->makeTenant(['slug' => 'salao']))->create();

        $this->teamPost($tenant, $owner, [
            'audience' => AnnouncementAudience::Escolhidos->value,
            'user_ids' => [$foreign->id],
        ])->assertSessionHasErrors(['user_ids.0' => 'Escolha só pessoas da sua equipe com acesso ativo.']);

        $this->assertSame(0, Announcement::count());
        $this->assertSame(0, AnnouncementRecipient::count());
    }

    public function test_owner_cannot_pick_himself_or_a_platform_audience(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        User::factory()->staffOf($tenant)->create();

        $this->teamPost($tenant, $owner, [
            'audience' => AnnouncementAudience::Escolhidos->value,
            'user_ids' => [$owner->id],
        ])->assertSessionHasErrors('user_ids.0');

        $this->teamPost($tenant, $owner, ['audience' => AnnouncementAudience::DonosEEquipe->value])
            ->assertSessionHasErrors('audience');
    }

    public function test_team_without_active_logins_is_refused_with_a_message(): void
    {
        $tenant = $this->makeTenant();

        $this->teamPost($tenant, $this->makeOwner($tenant))
            ->assertSessionHasErrors(['audience' => 'Ninguém da sua equipe tem acesso ativo ao painel. Crie os acessos em Equipe.']);
    }

    public function test_platform_announcement_reaches_owners_only_by_default(): void
    {
        $barbershop = $this->makeTenant(['slug' => 'barbearia']);
        $closed = $this->makeTenant(['slug' => 'fechado', 'active' => false]);
        $owner = $this->makeOwner($barbershop);
        $staff = User::factory()->staffOf($barbershop)->create();
        $this->makeOwner($closed, ['email' => 'fechado@exemplo.com']);
        $this->makeOwner($barbershop, ['email' => 'inativo@exemplo.com', 'active' => false]);

        $this->platformPost()->assertSessionHasNoErrors();

        $announcement = Announcement::firstOrFail();

        $this->assertNull($announcement->tenant_id);
        $this->assertSame([$owner->id], $announcement->recipients()->pluck('user_id')->all());
        $this->assertNotContains($staff->id, $announcement->recipients()->pluck('user_id')->all());
    }

    public function test_platform_announcement_reaches_the_team_when_the_audience_asks(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $staff = User::factory()->staffOf($tenant)->create();
        $this->seller();

        $this->platformPost(['audience' => AnnouncementAudience::DonosEEquipe->value])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$owner->id, $staff->id],
            Announcement::firstOrFail()->recipients()->pluck('user_id')->all()
        );
    }

    public function test_platform_announcement_can_be_limited_by_mode(): void
    {
        $services = $this->makeTenant(['slug' => 'barbearia']);
        $products = $this->makeTenant(['slug' => 'cookies', 'mode' => TenantMode::Produtos]);
        $this->makeOwner($services);
        $baker = $this->makeOwner($products, ['email' => 'cookies@exemplo.com']);

        $this->platformPost(['mode' => TenantMode::Produtos->value])->assertSessionHasNoErrors();

        $this->assertSame([$baker->id], Announcement::firstOrFail()->recipients()->pluck('user_id')->all());
    }

    public function test_recipient_opens_only_what_is_his(): void
    {
        $tenant = $this->makeTenant();
        $marcos = User::factory()->staffOf($tenant)->create();
        $rodrigo = User::factory()->staffOf($tenant)->create();
        $announcement = $this->publishTo($tenant, [$marcos]);

        $this->actingAs($rodrigo)
            ->get($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}"))
            ->assertNotFound();

        $this->actingAs($rodrigo)
            ->post($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}/lido"))
            ->assertNotFound();

        $this->actingAs($rodrigo)
            ->get($this->tenantUrl($tenant, "/painel/dashboard?comunicado={$announcement->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.open', null)
                ->has('inbox.items', 0));

        $this->actingAs($marcos)
            ->get($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}"))
            ->assertRedirect($this->tenantUrl($tenant, "/painel/dashboard?comunicado={$announcement->id}"));

        $this->actingAs($marcos)
            ->get($this->tenantUrl($tenant, "/painel/dashboard?comunicado={$announcement->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.open.id', $announcement->id)
                ->where('inbox.open.body', 'Corpo do recado')
                ->where('inbox.open.sender', $tenant->name));

        $this->assertNull(AnnouncementRecipient::where('user_id', $rodrigo->id)->first());
    }

    public function test_marking_as_read(): void
    {
        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();
        $announcement = $this->publishTo($tenant, [$staff]);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.unread', 1)
                ->where('inbox.items.0.read', false));

        $this->actingAs($staff)
            ->from($this->tenantUrl($tenant, '/painel/dashboard'))
            ->post($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}/lido"))
            ->assertRedirect($this->tenantUrl($tenant, '/painel/dashboard'));

        $this->assertNotNull(AnnouncementRecipient::where('user_id', $staff->id)->value('read_at'));

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.unread', 0)
                ->where('inbox.items.0.read', true));
    }

    public function test_highlight_shows_up_once(): void
    {
        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();
        $announcement = $this->publishTo($tenant, [$staff], highlight: true);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('inbox.highlight', $announcement->id));

        $this->post($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}/lido"));

        $this->get($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('inbox.highlight', null));
    }

    public function test_without_highlight_it_only_goes_to_the_bell(): void
    {
        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();
        $this->publishTo($tenant, [$staff]);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.highlight', null)
                ->where('inbox.open', null)
                ->has('inbox.items', 1));
    }

    public function test_removing_takes_it_out_of_the_bell(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $staff = User::factory()->staffOf($tenant)->create();
        $this->teamPost($tenant, $owner);
        $announcement = Announcement::firstOrFail();

        $this->actingAs($owner)
            ->delete($this->tenantUrl($tenant, "/painel/comunicados/{$announcement->id}"))
            ->assertRedirect($this->tenantUrl($tenant, '/painel/comunicados'));

        $this->assertSoftDeleted('announcements', ['id' => $announcement->id]);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.unread', 0)
                ->has('inbox.items', 0));

        $this->get($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}"))->assertNotFound();
    }

    public function test_owner_cannot_see_or_remove_another_business_announcement(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'salao']);
        $foreign = $this->publishTo($other, [User::factory()->staffOf($other)->create()]);
        $platform = Announcement::create([
            'audience' => AnnouncementAudience::Donos,
            'title' => 'Da plataforma',
            'body' => 'x',
            'published_at' => now(),
        ]);

        $this->actingAs($this->makeOwner($tenant));

        $this->get($this->tenantUrl($tenant, "/painel/comunicados/{$foreign->id}"))->assertNotFound();
        $this->delete($this->tenantUrl($tenant, "/painel/comunicados/{$foreign->id}"))->assertNotFound();
        $this->delete($this->tenantUrl($tenant, "/painel/comunicados/{$platform->id}"))->assertNotFound();

        $this->assertNull($foreign->fresh()->deleted_at);
        $this->assertNull($platform->fresh()->deleted_at);
    }

    public function test_owner_and_admin_see_who_read(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $read = User::factory()->staffOf($tenant)->create(['name' => 'Marcos Leu']);
        User::factory()->staffOf($tenant)->create(['name' => 'Rodrigo Não Leu']);
        $this->teamPost($tenant, $owner);
        $announcement = Announcement::firstOrFail();
        AnnouncementRecipient::where('user_id', $read->id)->update(['read_at' => now()]);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, "/painel/comunicados/{$announcement->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Announcements/Show')
                ->where('announcement.read', 1)
                ->where('announcement.recipients', 2)
                ->where('readers.0.name', 'Marcos Leu')
                ->where('readers.1.read_at', null));

        $this->makeOwner($this->makeTenant(['slug' => 'outro']), ['email' => 'outro@exemplo.com']);
        app(TenantContext::class)->forget();
        $this->platformPost()->assertSessionHasNoErrors();
        $platform = Announcement::whereNull('tenant_id')->firstOrFail();

        $this->get('http://localhost/admin/comunicados/'.$platform->id)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Announcements/Show')
                ->where('announcement.recipients', 2)
                ->has('readers', 2)
                ->where('readers.0.read_at', null)
                ->whereNot('readers.0.business', null));
    }

    public function test_publishing_broadcasts_on_each_recipient_channel(): void
    {
        Event::fake([AnnouncementPublished::class]);

        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();
        User::factory()->staffOf($tenant)->create();

        $this->publishTo($tenant, [$staff]);

        Event::assertDispatched(AnnouncementPublished::class, function (AnnouncementPublished $event) use ($tenant, $staff) {
            return collect($event->broadcastOn())->pluck('name')->all() === [
                "private-tenant.{$tenant->id}.user.{$staff->id}.announcements",
            ] && $event->broadcastWith()['sender'] === $tenant->name;
        });
    }

    public function test_channel_authorization_checks_tenant_and_user(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'salao']);
        $owner = $this->makeOwner($tenant);
        $staff = User::factory()->staffOf($tenant)->create();

        $channel = Broadcast::driver()->getChannels()['tenant.{tenantId}.user.{userId}.announcements'];

        app(TenantContext::class)->set($tenant);

        $this->assertTrue($channel($staff, $tenant->id, $staff->id));
        $this->assertTrue($channel($owner, $tenant->id, $owner->id));
        $this->assertFalse($channel($owner, $tenant->id, $staff->id));

        app(TenantContext::class)->set($other);

        $this->assertFalse($channel($staff, $tenant->id, $staff->id));
        $this->assertFalse($channel($staff, $other->id, $staff->id));

        app(TenantContext::class)->set($tenant);
        $staff->update(['active' => false]);

        $this->assertFalse($channel($staff->fresh(), $tenant->id, $staff->id));
    }

    public function test_push_goes_only_to_the_recipients(): void
    {
        config(['webpush.enabled' => true]);

        $tenant = $this->makeTenant();
        $marcos = User::factory()->staffOf($tenant)->create();
        $rodrigo = User::factory()->staffOf($tenant)->create();

        foreach ([$marcos, $rodrigo] as $user) {
            PushSubscription::create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'endpoint' => 'https://push.exemplo.com/'.$user->id,
                'public_key' => 'chave',
                'auth_token' => 'token',
            ]);
        }

        Event::fake([AnnouncementPublished::class]);
        $announcement = $this->publishTo($tenant, [$marcos]);

        $push = new class extends WebPushService
        {
            public array $sentTo = [];

            public array $payload = [];

            public function enabled(): bool
            {
                return true;
            }

            public function send(Collection $subscriptions, array $payload): int
            {
                $this->sentTo = $subscriptions->pluck('user_id')->all();
                $this->payload = $payload;

                return $subscriptions->count();
            }
        };

        Event::assertDispatched(AnnouncementPublished::class, function (AnnouncementPublished $event) use ($push) {
            (new SendAnnouncementPush($push))->handle($event);

            return true;
        });

        $this->assertSame([$marcos->id], $push->sentTo);
        $this->assertSame('/painel/avisos/'.$announcement->id, $push->payload['url']);
    }

    public static function links(): array
    {
        return [
            'javascript' => ['javascript:alert(1)', false],
            'http sem s' => ['http://exemplo.com', false],
            'protocolo relativo' => ['//evil.com/painel', false],
            'barra invertida' => ['/\\evil.com', false],
            'tela do painel' => ['/painel/agendamentos', true],
            'https' => ['https://marcai.com.br/novidades', true],
        ];
    }

    #[DataProvider('links')]
    public function test_only_safe_links_are_accepted(string $link, bool $accepted): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        User::factory()->staffOf($tenant)->create();

        $response = $this->teamPost($tenant, $owner, ['link_url' => $link, 'link_label' => 'Abrir']);

        $accepted
            ? $response->assertSessionHasNoErrors()
            : $response->assertSessionHasErrors(['link_url' => 'O link precisa começar com / (uma tela do painel) ou com https://.']);
    }

    public function test_body_is_kept_as_plain_text(): void
    {
        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();
        $owner = $this->makeOwner($tenant);

        $this->teamPost($tenant, $owner, ['body' => "<img src=x onerror=alert(1)>\nlinha 2"]);

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.items.0.body', "<img src=x onerror=alert(1)>\nlinha 2"));
    }

    public function test_people_who_join_later_do_not_get_old_announcements(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        User::factory()->staffOf($tenant)->create();
        $this->teamPost($tenant, $owner);

        $newcomer = User::factory()->staffOf($tenant)->create();

        $this->actingAs($newcomer)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('inbox.items', 0));
    }

    public function test_the_central_panel_gets_no_inbox(): void
    {
        $this->actingAs($this->admin())
            ->get('http://localhost/admin/comunicados')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('inbox', null));
    }

    public function test_purge_eliminates_removed_announcements_and_their_recipients(): void
    {
        $tenant = $this->makeTenant();
        $staff = User::factory()->staffOf($tenant)->create();
        $announcement = $this->publishTo($tenant, [$staff]);
        $announcement->delete();
        $announcement->forceFill(['deleted_at' => now()->subDays(120)])->saveQuietly();

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseMissing('announcements', ['id' => $announcement->id]);
        $this->assertDatabaseMissing('announcement_recipients', ['announcement_id' => $announcement->id]);
    }
}
