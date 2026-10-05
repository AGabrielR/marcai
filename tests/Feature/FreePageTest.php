<?php

namespace Tests\Feature;

use App\Enums\FunnelEvent;
use App\Enums\ProspectSource;
use App\Enums\ProspectStatus;
use App\Enums\UserRole;
use App\Models\Prospect;
use App\Models\TelegramNotice;
use App\Models\User;
use App\Services\PlatformDigestService;
use App\Services\ProspectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class FreePageTest extends TenantTestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true, 'name' => 'Antonio Gabriel']);
    }

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'niche' => 'barbearia',
            'name' => 'Barbearia do Zé',
            'phone' => '(67) 99123-4567',
            'contact_name' => 'José',
            'city' => 'Coxim',
            'instagram' => '@barbeariadoze',
            'origin' => 'instagram',
        ], $overrides);
    }

    public function test_the_page_opens_only_on_the_central_domain(): void
    {
        $this->get('http://localhost/pagina-gratis')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Central/FreePage')->has('niches', count(\App\Support\DemoTemplates::keys()))->where('result', null));

        $tenant = $this->makeTenant();
        $this->get($this->tenantUrl($tenant, '/pagina-gratis'))->assertNotFound();
    }

    public function test_a_request_builds_the_page_and_lands_first_in_the_admin_queue(): void
    {
        $this->post('http://localhost/pagina-gratis', $this->payload())->assertRedirect('http://localhost/pagina-gratis');

        $prospect = Prospect::firstOrFail();
        $this->assertSame(ProspectSource::Site, $prospect->source);
        $this->assertSame(ProspectStatus::Novo, $prospect->status);
        $this->assertSame($this->admin->id, $prospect->user_id);
        $this->assertSame('barbeariadoze', $prospect->instagram);
        $this->assertNotNull($prospect->contacted_at);
        $this->assertNotNull($prospect->demo_tenant_id);
        $this->assertTrue($prospect->demo->isProspectDemo());
        $this->assertSame(1, (int) DB::table('funnel_daily')->where('event', FunnelEvent::PaginaPedida->value)->where('source', 'instagram')->value('count'));

        $this->get('http://localhost/pagina-gratis')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('result.status', 'created')
                ->where('result.url', $prospect->demo->url));

        Prospect::create(['user_id' => $this->admin->id, 'name' => 'Da lista', 'phone' => '67999990000', 'niche' => 'salao', 'status' => ProspectStatus::Novo]);
        app(ProspectService::class)->createDemo(Prospect::where('name', 'Da lista')->firstOrFail());

        $this->actingAs($this->admin)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('queue.0.kind', 'requested')
                ->where('queue.0.from_site', true)
                ->where('queue.0.message', fn ($text) => str_contains($text, 'Oi, José!') && str_contains($text, $prospect->demo->url) && str_contains($text, '#planos'))
                ->where('siteLink', 'http://localhost/pagina-gratis'));

        $this->actingAs($this->admin)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/enviada")->assertOk();
        $this->assertSame(ProspectStatus::Contatado, $prospect->fresh()->status);
        $this->assertNotNull($prospect->fresh()->next_follow_up_on);
    }

    public function test_the_seller_link_puts_the_lead_on_the_seller_list(): void
    {
        $partner = \App\Models\Partner::create(['name' => 'Camila Ferraz', 'active' => true]);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => $partner->id, 'active' => true]);

        $this->post('http://localhost/pagina-gratis', $this->payload(['seller' => $seller->id]))->assertRedirect("http://localhost/pagina-gratis?vendedor={$seller->id}");
        $this->assertSame($seller->id, Prospect::firstOrFail()->user_id);

        $owner = User::factory()->create(['role' => UserRole::Cliente, 'active' => true]);
        $this->post('http://localhost/pagina-gratis', $this->payload(['seller' => $owner->id, 'phone' => '(67) 99123-0000', 'instagram' => null]));
        $this->assertSame($this->admin->id, Prospect::latest('id')->firstOrFail()->user_id);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('siteLink', "http://localhost/pagina-gratis?vendedor={$seller->id}"));
    }

    public function test_a_known_number_a_robot_and_a_full_week_never_create_pages(): void
    {
        $this->post('http://localhost/pagina-gratis', $this->payload());
        $this->post('http://localhost/pagina-gratis', $this->payload(['name' => 'Outro nome']));
        $this->assertSame(1, Prospect::count());
        $this->get('http://localhost/pagina-gratis')->assertInertia(fn (AssertableInertia $page) => $page->where('result.status', 'known'));

        $this->post('http://localhost/pagina-gratis', $this->payload(['phone' => '(67) 99123-1111', 'instagram' => null, 'website' => 'http://spam']))->assertSessionHasErrors('website');
        $this->assertSame(1, Prospect::count());

        for ($i = 1; $i < ProspectService::SITE_PAGES_PER_WEEK; $i++) {
            Prospect::create(['user_id' => $this->admin->id, 'name' => "Site {$i}", 'phone' => '6799000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'niche' => 'barbearia', 'status' => ProspectStatus::Novo, 'source' => ProspectSource::Site, 'demo_tenant_id' => $this->makeTenant(['slug' => "site-{$i}"])->id]);
        }

        $result = app(ProspectService::class)->requestFromSite($this->payload(['phone' => '(67) 99123-2222', 'instagram' => null]));
        $this->assertSame('queued', $result['status']);
        $this->assertNull($result['prospect']->demo_tenant_id);
    }

    public function test_too_many_requests_from_the_same_place_are_refused(): void
    {
        foreach (['1111', '2222', '3333'] as $end) {
            $this->post('http://localhost/pagina-gratis', $this->payload(['phone' => "(67) 99123-{$end}", 'instagram' => null]))->assertSessionHasNoErrors();
        }

        $this->post('http://localhost/pagina-gratis', $this->payload(['phone' => '(67) 99123-4444', 'instagram' => null]))->assertSessionHasErrors('name');
        $this->assertSame(3, Prospect::count());
    }

    public function test_the_telegram_tells_about_each_request_once(): void
    {
        TelegramNotice::query()->create(['key' => 'ligado']);
        $this->post('http://localhost/pagina-gratis', $this->payload());
        $digest = app(PlatformDigestService::class);

        $alerts = array_values(array_filter($digest->alerts(), fn ($line) => str_contains($line, 'página grátis')));
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Barbearia do Zé (Barbearia, Coxim)', $alerts[0]);
        $this->assertStringNotContainsString('99123', $alerts[0]);
        $this->assertSame([], array_values(array_filter($digest->alerts(), fn ($line) => str_contains($line, 'página grátis'))));
    }
}
