<?php

namespace Tests\Feature;

use App\Enums\FunnelEvent;
use App\Enums\UserRole;
use App\Models\FunnelDaily;
use App\Models\Partner;
use App\Models\User;
use App\Services\FunnelService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class FunnelTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function funnel(): FunnelService
    {
        return app(FunnelService::class);
    }

    protected function tally(FunnelEvent $event, ?string $source = null): int
    {
        return (int) FunnelDaily::query()
            ->where('event', $event->value)
            ->when($source, fn ($query) => $query->where('source', $source))
            ->sum('count');
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true, 'email' => 'admin@agenda.local']);
    }

    protected function bookPayload(): array
    {
        return [
            'service_id' => null,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ];
    }

    public function test_the_same_session_counts_once_per_day_and_event(): void
    {
        $this->funnel()->record(FunnelEvent::Visita, 'instagram', 'sessao-a');
        $this->funnel()->record(FunnelEvent::Visita, 'instagram', 'sessao-a');
        $this->funnel()->record(FunnelEvent::Visita, 'instagram', 'sessao-b');
        $this->funnel()->record(FunnelEvent::CliqueApresentacao, 'instagram', 'sessao-a');

        $this->assertSame(2, $this->tally(FunnelEvent::Visita, 'instagram'));
        $this->assertSame(1, $this->tally(FunnelEvent::CliqueApresentacao, 'instagram'));
        $this->assertSame(2, FunnelDaily::count());

        $this->travel(1)->days();
        $this->funnel()->record(FunnelEvent::Visita, 'instagram', 'sessao-a');

        $this->assertSame(3, $this->tally(FunnelEvent::Visita, 'instagram'));
    }

    public function test_the_source_comes_from_the_link_or_the_referrer_and_unknown_values_become_others(): void
    {
        $this->assertSame('instagram', $this->funnel()->normalizeSource('Instagram'));
        $this->assertSame('instagram', $this->funnel()->normalizeSource(null, 'https://l.instagram.com/?u=x'));
        $this->assertSame('google', $this->funnel()->normalizeSource('', 'https://www.google.com.br/'));
        $this->assertSame('facebook', $this->funnel()->normalizeSource(null, 'https://l.facebook.com/'));
        $this->assertSame('whatsapp', $this->funnel()->normalizeSource(null, 'https://wa.me/'));
        $this->assertSame('direto', $this->funnel()->normalizeSource(null, null));
        $this->assertSame('direto', $this->funnel()->normalizeSource(null, 'http://localhost/termos'));
        $this->assertSame('outros', $this->funnel()->normalizeSource('<script>'));
        $this->assertSame('outros', $this->funnel()->normalizeSource(null, 'https://bing.com/'));
        $this->assertSame('paginas', $this->funnel()->normalizeSource(null, 'http://barbearia.localhost/'));
        $this->assertSame('tiktok', $this->funnel()->normalizeSource(null, 'https://www.tiktok.com/@marcai'));
    }

    public function test_the_report_tells_where_today_and_each_day_came_from(): void
    {
        $this->funnel()->record(FunnelEvent::Visita, 'instagram');
        $this->funnel()->record(FunnelEvent::Visita, 'instagram');
        $this->funnel()->record(FunnelEvent::Visita, 'direto');
        $this->funnel()->record(FunnelEvent::PaginaPedida, 'instagram');
        $this->travel(-3)->days();
        $this->funnel()->record(FunnelEvent::Visita, 'google');
        $this->travelBack();

        $report = $this->funnel()->report(7);

        $this->assertSame(3, $report['today']['visits']);
        $this->assertSame('Hoje', $report['today']['label']);
        $this->assertSame(['instagram' => 2, 'direto' => 1], collect($report['today']['sources'])->pluck('visits', 'key')->all());
        $this->assertSame(1, $report['today']['pages']);
        $this->assertCount(2, $report['daily']);
        $this->assertSame('Hoje', $report['daily'][0]['label']);
        $this->assertSame('google', $report['daily'][1]['sources'][0]['key']);
        $this->assertSame(['instagram' => 2, 'direto' => 1], end($report['series'])['by_source']);
    }

    public function test_the_browser_counts_visits_and_clicks_but_never_a_booking(): void
    {
        $this->postJson('http://localhost/funil', ['event' => 'visita', 'origin' => 'instagram'])
            ->assertOk()
            ->assertJson(['source' => 'instagram']);
        $this->postJson('http://localhost/funil', ['event' => 'clique_whatsapp', 'origin' => 'instagram'])->assertOk();
        $this->postJson('http://localhost/funil', ['event' => 'apresentacao_marcada', 'origin' => 'instagram'])->assertUnprocessable();

        $this->assertSame(1, $this->tally(FunnelEvent::Visita, 'instagram'));
        $this->assertSame(1, $this->tally(FunnelEvent::CliqueWhatsapp, 'instagram'));
        $this->assertSame(0, $this->tally(FunnelEvent::ApresentacaoMarcada));
    }

    public function test_a_business_page_cannot_feed_the_funnel(): void
    {
        $tenant = $this->makeTenant();

        $this->postJson($this->tenantUrl($tenant, '/funil'), ['event' => 'visita'])->assertNotFound();

        $this->assertSame(0, FunnelDaily::count());
    }

    public function test_a_presentation_booked_on_the_sales_page_counts_with_its_source(): void
    {
        $sales = $this->makeTenant(['slug' => config('app.sales_slug')]);
        $service = $this->makeService($sales);

        $this->get($this->tenantUrl($sales, '/?origem=instagram'))->assertOk();
        $this->post($this->tenantUrl($sales, '/agendar'), ['service_id' => $service->id] + $this->bookPayload())->assertRedirect();

        $this->assertSame(1, $this->tally(FunnelEvent::ApresentacaoMarcada, 'instagram'));
    }

    public function test_a_presentation_without_a_source_counts_as_direct(): void
    {
        $sales = $this->makeTenant(['slug' => config('app.sales_slug')]);
        $service = $this->makeService($sales);

        $this->post($this->tenantUrl($sales, '/agendar'), ['service_id' => $service->id] + $this->bookPayload())->assertRedirect();

        $this->assertSame(1, $this->tally(FunnelEvent::ApresentacaoMarcada, 'direto'));
    }

    public function test_bookings_on_other_businesses_or_from_the_panel_do_not_count(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->get($this->tenantUrl($tenant, '/?origem=instagram'))->assertOk();
        $this->post($this->tenantUrl($tenant, '/agendar'), ['service_id' => $service->id] + $this->bookPayload())->assertRedirect();

        $sales = $this->makeTenant(['slug' => config('app.sales_slug')]);
        $salesService = $this->makeService($sales);

        $this->actingAs($this->makeOwner($sales))
            ->post($this->tenantUrl($sales, '/painel/agendamentos'), ['service_id' => $salesService->id] + $this->bookPayload())
            ->assertRedirect();

        $this->assertSame(0, $this->tally(FunnelEvent::ApresentacaoMarcada));
    }

    public function test_the_admin_sees_the_funnel_tab_and_the_dashboard_card(): void
    {
        $admin = $this->admin();
        $this->funnel()->record(FunnelEvent::Visita, 'instagram', 'a');
        $this->funnel()->record(FunnelEvent::Visita, 'google', 'b');
        $this->funnel()->record(FunnelEvent::CliqueApresentacao, 'instagram', 'a');
        $this->funnel()->record(FunnelEvent::ApresentacaoMarcada, 'instagram');

        $this->actingAs($admin)->get('http://localhost/admin/acessos?aba=funil&dias=7')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tab', 'funil')
                ->where('funnel.days', 7)
                ->where('funnel.totals.visits', 2)
                ->where('funnel.totals.booked', 1)
                ->where('funnel.rates.click', 50)
                ->where('funnel.rates.booking', 100)
                ->where('funnel.sources.0.key', 'instagram')
                ->has('funnel.series', 7));

        $this->actingAs($admin)->get('http://localhost/admin/acessos?aba=funil&dias=90')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('funnel.series', 13));

        $this->actingAs($admin)->get('http://localhost/admin/dashboard')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('funnel.days', 30)
                ->where('funnel.totals.visits', 2));
    }

    public function test_sellers_cannot_see_the_funnel(): void
    {
        $seller = User::factory()->create([
            'role' => UserRole::Vendedor,
            'tenant_id' => null,
            'partner_id' => Partner::create(['name' => 'Camila Ferraz', 'slug' => 'camila-ferraz'])->id,
        ]);

        $this->actingAs($seller)->get('http://localhost/admin/acessos?aba=funil')->assertForbidden();
        $this->actingAs($seller)->get('http://localhost/admin/dashboard')->assertForbidden();
    }

    public function test_a_landing_visit_that_only_led_to_the_login_page_is_discounted(): void
    {
        $this->funnel()->record(FunnelEvent::Visita, 'instagram', 'sessao-dono');
        $this->funnel()->record(FunnelEvent::Visita, 'instagram', 'sessao-cliente');

        $this->assertTrue($this->funnel()->discountLoginVisit('sessao-dono'));
        $this->assertSame(1, $this->tally(FunnelEvent::Visita, 'instagram'));

        $this->assertFalse($this->funnel()->discountLoginVisit('sessao-dono'));
        $this->assertFalse($this->funnel()->record(FunnelEvent::Visita, 'instagram', 'sessao-dono'));
        $this->assertFalse($this->funnel()->discountLoginVisit('sessao-sem-visita'));
        $this->assertSame(1, $this->tally(FunnelEvent::Visita, 'instagram'));
    }

    public function test_only_the_central_login_page_discounts_and_a_logged_in_person_never_counts(): void
    {
        $tenant = $this->makeTenant();

        $this->mock(FunnelService::class, function ($mock) {
            $mock->shouldReceive('discountLoginVisit')->once();
            $mock->shouldReceive('normalizeSource')->andReturn('instagram');
            $mock->shouldReceive('record')->never();
        });

        $this->get('http://localhost/login')->assertOk();
        $this->get($this->tenantUrl($tenant, '/login'))->assertOk();
        app(TenantContext::class)->set(null);

        $this->actingAs($this->admin())->postJson('http://localhost/funil', ['event' => 'visita', 'origin' => 'instagram'])->assertOk();
    }
}
