<?php

namespace Tests\Feature;

use App\Enums\AccessEvent;
use App\Enums\UserRole;
use App\Events\PresenceChanged;
use App\Models\AccessLog;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PresenceService;
use App\Support\TenantContext;
use App\Support\UserAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AccessTest extends TenantTestCase
{
    use RefreshDatabase;

    protected const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    protected function presence(): PresenceService
    {
        return app(PresenceService::class);
    }

    protected function visit(?User $user = null, ?Tenant $tenant = null, string $session = 'sessao-a', array $impersonator = []): Request
    {
        app(TenantContext::class)->set($tenant);

        $request = Request::create('/presenca', 'POST', server: ['HTTP_USER_AGENT' => self::IPHONE]);
        $store = new Store('marcai', new ArraySessionHandler(120), str_pad(preg_replace('/[^A-Za-z0-9]/', '', $session), 40, 'x'));

        if ($impersonator) {
            $store->put('impersonator', $impersonator);
        }

        $request->setLaravelSession($store);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true, 'email' => 'admin@agenda.local']);
    }

    public function test_a_logged_person_shows_up_with_who_where_and_on_which_device(): void
    {
        $tenant = $this->makeTenant(['name' => 'Barbearia Navalha']);
        $owner = $this->makeOwner($tenant, ['name' => 'Marcos Barbeiro']);

        $this->presence()->touch('aba-do-marcos', $this->visit($owner, $tenant), '/painel/dashboard');

        $online = $this->presence()->snapshot();

        $this->assertSame(1, $online['totals']['users']);
        $this->assertSame('Marcos Barbeiro', $online['users'][0]['name']);
        $this->assertSame('Barbearia Navalha', $online['users'][0]['tenant']);
        $this->assertSame('Painel', $online['users'][0]['area']);
        $this->assertSame('Agenda do dia', $online['users'][0]['screen']);
        $this->assertSame('Safari no iPhone', $online['users'][0]['device']);
        $this->assertNotNull($owner->fresh()->last_seen_at);
    }

    public function test_visitors_are_only_counted_never_identified(): void
    {
        $tenant = $this->makeTenant(['name' => 'Candy Cookies']);

        $this->presence()->touch('visitante-um', $this->visit(null, $tenant, 'sessao-1'), '/');
        $this->presence()->touch('visitante-um-b', $this->visit(null, $tenant, 'sessao-1'), '/');
        $this->presence()->touch('visitante-dois', $this->visit(null, $tenant, 'sessao-2'), '/agendamento/ABC123');
        $this->presence()->touch('visitante-site', $this->visit(null, null, 'sessao-3'), '/');

        $online = $this->presence()->snapshot();

        $this->assertSame(0, $online['totals']['users']);
        $this->assertSame(3, $online['totals']['visitors']);
        $this->assertSame(['place' => 'Candy Cookies', 'count' => 2], $online['visitors'][0]);
        $this->assertSame(['place' => 'Site do Marcaí', 'count' => 1], $online['visitors'][1]);
        $this->assertStringNotContainsString('ABC123', json_encode($online));
    }

    public function test_the_admin_screen_is_told_only_when_something_changes(): void
    {
        Event::fake([PresenceChanged::class]);
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->presence()->touch('aba-do-dono', $this->visit($owner, $tenant), '/painel/dashboard');
        $this->presence()->touch('aba-do-dono', $this->visit($owner, $tenant), '/painel/dashboard');
        Event::assertDispatchedTimes(PresenceChanged::class, 1);

        $this->presence()->touch('aba-do-dono', $this->visit($owner, $tenant), '/painel/clientes/12');
        Event::assertDispatchedTimes(PresenceChanged::class, 2);
        $this->assertSame('Clientes', $this->presence()->snapshot()['users'][0]['screen']);
    }

    public function test_whoever_stops_answering_leaves_the_list_and_the_admin_is_told(): void
    {
        Event::fake([PresenceChanged::class]);
        $tenant = $this->makeTenant();

        $this->presence()->touch('visitante', $this->visit(null, $tenant), '/');
        $this->travel(PresenceService::TTL_SECONDS + 1)->seconds();

        $this->assertSame(0, $this->presence()->snapshot()['totals']['visitors']);
        $this->artisan('marcai:online')->assertSuccessful();

        Event::assertDispatchedTimes(PresenceChanged::class, 2);
        $this->assertFalse($this->presence()->sweep());
    }

    public function test_only_the_same_browser_can_close_its_own_tab(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $this->presence()->touch('aba-do-dono', $this->visit($owner, $tenant, 'sessao-dono'), '/painel/dashboard');

        $this->presence()->leave('aba-do-dono', $this->visit(null, $tenant, 'sessao-intrusa'));
        $this->assertSame(1, $this->presence()->snapshot()['totals']['users']);

        $this->presence()->leave('aba-do-dono', $this->visit($owner, $tenant, 'sessao-dono'));
        $this->assertSame(0, $this->presence()->snapshot()['totals']['users']);
    }

    public function test_many_tabs_of_the_same_person_count_once(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->presence()->touch('aba-um-xx', $this->visit($owner, $tenant), '/painel/dashboard');
        $this->presence()->touch('aba-dois-x', $this->visit($owner, $tenant), '/painel/agendamentos');

        $online = $this->presence()->snapshot();

        $this->assertSame(1, $online['totals']['users']);
        $this->assertSame(2, $online['users'][0]['tabs']);
    }

    public function test_support_inside_a_client_panel_is_flagged_and_does_not_count_as_the_owner_visit(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->presence()->touch('aba-suporte', $this->visit($owner, $tenant, 'sessao-suporte', ['id' => 1, 'name' => 'Antonio']), '/painel/dashboard');

        $this->assertSame('Antonio', $this->presence()->snapshot()['users'][0]['impersonator']);
        $this->assertNull($owner->fresh()->last_seen_at);
    }

    public function test_the_heartbeat_endpoint_works_on_both_domains_and_rejects_bad_input(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/presenca'), ['tab' => 'aba-publica-1', 'path' => '/'])->assertNoContent();
        $this->post('http://localhost/presenca', ['tab' => 'aba-central-1', 'path' => '/'])->assertNoContent();
        $this->postJson('http://localhost/presenca', ['tab' => 'x', 'path' => 'sem-barra'])->assertStatus(422);

        $this->assertSame(2, $this->presence()->snapshot()['totals']['visitors']);
    }

    public function test_only_an_active_admin_on_the_central_domain_listens_to_the_presence_channel(): void
    {
        $channel = Broadcast::driver()->getChannels()['platform.presence'];
        $tenant = $this->makeTenant();
        $admin = $this->admin();
        $owner = $this->makeOwner($tenant);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => Partner::create(['name' => 'Camila Ferraz', 'slug' => 'camila-ferraz'])->id]);

        app(TenantContext::class)->set(null);
        $this->assertTrue($channel($admin));
        $this->assertFalse($channel($owner));
        $this->assertFalse($channel($seller));

        app(TenantContext::class)->set($tenant);
        $this->assertFalse($channel($admin));

        app(TenantContext::class)->set(null);
        $admin->update(['active' => false]);
        $this->assertFalse($channel($admin));
    }

    public function test_logins_logouts_and_wrong_passwords_are_recorded(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant, ['email' => 'dono@salao.com']);
        $url = $this->tenantUrl($tenant, '/login');

        $this->withHeader('User-Agent', self::IPHONE)->from($url)->post($url, ['login' => 'dono@salao.com', 'password' => 'errada']);
        $this->withHeader('User-Agent', self::IPHONE)->from($url)->post($url, ['login' => 'ninguem@salao.com', 'password' => 'errada']);
        $this->withHeader('User-Agent', self::IPHONE)->post($url, ['login' => 'dono@salao.com', 'password' => 'password'])->assertRedirect();
        $this->post($this->tenantUrl($tenant, '/logout'));

        $logs = AccessLog::query()->orderBy('id')->get();

        $this->assertSame([AccessEvent::SenhaErrada, AccessEvent::SenhaErrada, AccessEvent::Entrada, AccessEvent::Saida], $logs->pluck('event')->all());
        $this->assertSame($owner->id, $logs[0]->user_id);
        $this->assertSame('do***@salao.com', $logs[0]->login);
        $this->assertNull($logs[1]->user_id);
        $this->assertSame('ni***@salao.com', $logs[1]->login);
        $this->assertSame($tenant->id, $logs[2]->tenant_id);
        $this->assertSame('Safari no iPhone', $logs[2]->device);
        $this->assertSame('127.0.0.1', $logs[2]->ip);
    }

    public function test_the_fifth_wrong_password_is_recorded_as_a_lockout(): void
    {
        $admin = $this->admin();

        foreach (range(1, 5) as $try) {
            $this->from('http://localhost/login')->post('http://localhost/login', ['login' => $admin->email, 'password' => 'errada']);
        }

        $this->assertSame(4, AccessLog::where('event', AccessEvent::SenhaErrada)->count());
        $this->assertSame(1, AccessLog::where('event', AccessEvent::Bloqueio)->count());
    }

    public function test_a_refused_login_is_recorded(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $owner->update(['active' => false]);

        $this->from($this->tenantUrl($tenant, '/login'))->post($this->tenantUrl($tenant, '/login'), ['login' => $owner->email, 'password' => 'password']);

        $this->assertSame(AccessEvent::Recusado, AccessLog::sole()->event);
    }

    public function test_support_entering_and_leaving_a_client_panel_is_recorded_with_the_admin(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $admin = $this->admin();
        $link = URL::temporarySignedRoute('panel.impersonate', now()->addMinute(), ['tenant' => $tenant->id, 'admin' => $admin->id], absolute: false);

        $this->get($this->tenantUrl($tenant, $link))->assertRedirect();
        $this->post($this->tenantUrl($tenant, '/painel/sair-do-cliente'))->assertOk();

        $logs = AccessLog::query()->orderBy('id')->get();

        $this->assertSame([AccessEvent::SuporteEntrou, AccessEvent::SuporteSaiu], $logs->pluck('event')->all());
        $this->assertSame([$admin->id, $admin->id], $logs->pluck('actor_id')->all());
        $this->assertSame($owner->id, $logs[0]->user_id);
    }

    public function test_the_admin_sees_the_screen_and_filters_the_log(): void
    {
        $admin = $this->admin();
        $tenant = $this->makeTenant(['name' => 'Studio Bella']);
        $owner = $this->makeOwner($tenant, ['name' => 'Bella Souza']);
        AccessLog::create(['event' => AccessEvent::Entrada, 'user_id' => $owner->id, 'tenant_id' => $tenant->id, 'ip' => '200.1.2.3', 'device' => 'Chrome no Android']);
        AccessLog::create(['event' => AccessEvent::SenhaErrada, 'user_id' => $owner->id, 'tenant_id' => $tenant->id, 'login' => 'be***@x.com', 'ip' => '200.1.2.3']);

        $this->actingAs($admin)->get('http://localhost/admin/acessos')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Access/Index')
                ->where('tab', 'agora')
                ->where('logs', null)
                ->has('online.users'));

        $this->actingAs($admin)->get('http://localhost/admin/acessos?aba=registro&tipo='.AccessEvent::Entrada->value.'&busca=Bella')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('logs.data', 1)
                ->where('logs.data.0.user.name', 'Bella Souza')
                ->where('logs.data.0.tenant', 'Studio Bella')
                ->where('logs.data.0.event.label', 'Entrou'));
    }

    public function test_sellers_and_business_owners_cannot_open_the_screen(): void
    {
        $tenant = $this->makeTenant();
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => Partner::create(['name' => 'Camila Ferraz', 'slug' => 'camila-ferraz'])->id]);

        $this->actingAs($seller)->get('http://localhost/admin/acessos')->assertForbidden();
        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, '/admin/acessos'))->assertNotFound();
    }

    public function test_records_older_than_six_months_are_deleted(): void
    {
        $old = AccessLog::create(['event' => AccessEvent::Entrada, 'ip' => '1.1.1.1']);
        $old->forceFill(['created_at' => now()->subMonths(6)->subDay()])->save();
        $recent = AccessLog::create(['event' => AccessEvent::Entrada, 'ip' => '1.1.1.2']);
        $recent->forceFill(['created_at' => now()->subMonths(5)])->save();

        $this->artisan('marcai:saude --limpar')->expectsOutput('Registros de acesso apagados: 1')->assertSuccessful();

        $this->assertSame([$recent->id], AccessLog::pluck('id')->all());
    }

    public function test_devices_are_named_the_way_people_say_them(): void
    {
        $this->assertSame('Safari no iPhone', UserAgent::describe(self::IPHONE));
        $this->assertSame('Chrome no Android', UserAgent::describe('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36'));
        $this->assertSame('Edge no Windows', UserAgent::describe('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36 Edg/126.0'));
        $this->assertSame('Aparelho desconhecido', UserAgent::describe(null));
    }

    public function test_the_admin_client_list_shows_when_the_team_last_used_the_system(): void
    {
        $admin = $this->admin();
        $used = $this->makeTenant(['slug' => 'usado']);
        $this->makeTenant(['slug' => 'parado']);
        $this->presence()->touch('aba-do-dono', $this->visit($this->makeOwner($used), $used), '/painel/dashboard');
        app(TenantContext::class)->set(null);

        $this->actingAs($admin)->get('http://localhost/admin/tenants')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tenants', fn ($tenants) => collect($tenants)->firstWhere('slug', 'usado')['last_seen'] !== null
                    && collect($tenants)->firstWhere('slug', 'parado')['last_seen'] === null));
    }

    public function test_the_admin_top_bar_gets_the_online_count_and_the_socket_carries_only_numbers(): void
    {
        Event::fake([PresenceChanged::class]);
        $admin = $this->admin();
        $tenant = $this->makeTenant(['name' => 'Barbearia Navalha']);

        $this->presence()->touch('aba-do-dono', $this->visit($this->makeOwner($tenant, ['name' => 'Marcos Barbeiro']), $tenant), '/painel/dashboard');
        $this->presence()->touch('visitante', $this->visit(null, $tenant, 'sessao-v'), '/');
        app(TenantContext::class)->set(null);

        $this->actingAs($admin)->get('http://localhost/admin/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('onlineNow', ['users' => 1, 'visitors' => 1]));

        Event::assertDispatched(PresenceChanged::class, function (PresenceChanged $event) {
            $payload = $event->broadcastWith();

            return $payload['users'] === 1
                && $payload['visitors'] === 1
                && ! str_contains(json_encode($payload), 'Marcos')
                && ! str_contains(json_encode($payload), 'Navalha');
        });
    }

    public function test_sellers_and_business_owners_never_get_the_online_count(): void
    {
        $partner = Partner::create(['name' => 'Camila Ferraz']);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => $partner->id, 'active' => true]);
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($seller)->get('http://localhost/admin/tenants')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('onlineNow', null));

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('onlineNow', null));
    }
}
