<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class SeoTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://marcai.test']);
    }

    public function test_the_landing_is_indexable_with_canonical_description_and_structured_data(): void
    {
        $html = $this->get('http://localhost/')->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://marcai.test">', $html);
        $this->assertStringContainsString('<meta name="description" content="Sistema de agendamento online', $html);
        $this->assertStringContainsString('"@type":"SoftwareApplication"', $html);
        $this->assertStringContainsString('<title inertia>Agenda online e pedidos para o seu negócio · Marcaí</title>', $html);
    }

    public function test_login_and_panel_pages_stay_out_of_search(): void
    {
        $this->assertStringContainsString('noindex, nofollow', $this->get('http://localhost/login')->getContent());

        $tenant = $this->makeTenant();
        $this->assertStringContainsString('noindex, nofollow', $this->get($this->tenantUrl($tenant, '/login'))->getContent());
    }

    public function test_a_real_business_page_is_indexable_and_a_demo_is_not(): void
    {
        $tenant = $this->makeTenant(['name' => 'Barbearia do Zé']);
        $this->makeService($tenant);

        $html = $this->get($this->tenantUrl($tenant, '/'))->assertOk()->getContent();
        $this->assertStringContainsString('index, follow', $html);
        $this->assertStringContainsString('"@type":"LocalBusiness"', $html);
        $this->assertStringContainsString('Agendar horário em Barbearia do Zé', $html);

        $demo = $this->makeTenant(['slug' => 'demonstracao', 'is_demo' => true]);
        $this->makeService($demo);

        $this->assertStringContainsString('noindex, nofollow', $this->get($this->tenantUrl($demo, '/'))->getContent());
        $this->get($this->tenantUrl($demo, '/robots.txt'))->assertOk()->assertSee('Disallow: /', false)->assertDontSee('Sitemap:', false);
    }

    public function test_robots_points_to_the_sitemap_which_lists_only_real_businesses(): void
    {
        $real = $this->makeTenant(['slug' => 'de-verdade']);
        $this->makeTenant(['slug' => 'so-demonstracao', 'is_demo' => true]);

        $this->get('http://localhost/robots.txt')->assertOk()
            ->assertSee('Disallow: /painel', false)
            ->assertSee('Sitemap: https://marcai.test/sitemap.xml', false);

        $this->get('http://localhost/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>https://marcai.test/</loc>', false)
            ->assertSee('<loc>'.$real->url.'/</loc>', false)
            ->assertDontSee('so-demonstracao', false);

        $this->get($this->tenantUrl($real, '/sitemap.xml'))->assertNotFound();
    }
}
