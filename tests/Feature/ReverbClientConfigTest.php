<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ReverbClientConfigTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_the_browser_gets_the_reverb_key_from_the_server(): void
    {
        config([
            'broadcasting.client.key' => 'chave-publica',
            'broadcasting.client.host' => 'marcaionline.com.br',
            'broadcasting.client.port' => 443,
            'broadcasting.client.scheme' => 'https',
        ]);

        $this->get('/login')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('reverb.key', 'chave-publica')
                ->where('reverb.host', 'marcaionline.com.br')
                ->where('reverb.port', 443)
                ->where('reverb.scheme', 'https')
        );
    }

    public function test_the_internal_api_host_never_leaks_to_the_browser(): void
    {
        config([
            'broadcasting.client.host' => 'marcaionline.com.br',
            'broadcasting.connections.reverb.options.host' => 'reverb',
        ]);

        $this->get('/login')->assertInertia(
            fn (AssertableInertia $page) => $page->where('reverb.host', 'marcaionline.com.br')
        );
    }

    public function test_the_secret_is_never_shared(): void
    {
        config([
            'broadcasting.client.key' => 'chave-publica',
            'broadcasting.connections.reverb.secret' => 'segredo-que-nao-pode-vazar',
        ]);

        $props = $this->get('/login')->viewData('page')['props'];

        $this->assertArrayNotHasKey('secret', $props['reverb']);
        $this->assertStringNotContainsString(
            'segredo-que-nao-pode-vazar',
            json_encode($props),
            'O segredo do Reverb nao pode chegar ao navegador.',
        );
    }
}
