<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class ManifestTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_central_manifest_uses_the_platform_brand(): void
    {
        $this->get('http://localhost/manifest.webmanifest')
            ->assertOk()
            ->assertJsonPath('name', config('app.name'))
            ->assertJsonPath('display', 'standalone');
    }

    public function test_tenant_manifest_uses_the_tenant_brand(): void
    {
        $tenant = $this->makeTenant([
            'name' => 'Barbearia Navalha de Ouro',
            'primary_color' => '#FF0066',
            'secondary_color' => '#101010',
        ]);

        $this->get($this->tenantUrl($tenant, '/manifest.webmanifest'))
            ->assertOk()
            ->assertJsonPath('name', 'Barbearia Navalha de Ouro')
            ->assertJsonPath('short_name', 'Barbearia')
            ->assertJsonPath('theme_color', '#FF0066')
            ->assertJsonPath('background_color', '#101010')
            ->assertJsonPath('start_url', '/');
    }

    public function test_product_tenant_gets_an_order_flavoured_description(): void
    {
        $tenant = $this->makeTenant([
            'name' => 'Cookies da Ju',
            'mode' => \App\Enums\TenantMode::Produtos,
        ]);

        $this->get($this->tenantUrl($tenant, '/manifest.webmanifest'))
            ->assertOk()
            ->assertJsonPath('description', 'Faça seu pedido na Cookies da Ju.');
    }

    public function test_icon_is_generated_in_the_requested_size(): void
    {
        $tenant = $this->makeTenant();

        $response = $this->get($this->tenantUrl($tenant, '/app-icon-192.png'))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');

        $image = imagecreatefromstring($response->getContent());

        $this->assertSame(192, imagesx($image));
        $this->assertSame(192, imagesy($image));
    }

    public function test_unsupported_icon_size_is_rejected(): void
    {
        $tenant = $this->makeTenant();

        $this->get($this->tenantUrl($tenant, '/app-icon-64.png'))->assertNotFound();
    }
}
