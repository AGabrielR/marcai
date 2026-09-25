<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TenantTestCase;

class HttpsBehindProxyTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_forwarded_proto_makes_the_request_secure(): void
    {
        $this->get('http://localhost/up', ['X-Forwarded-Proto' => 'https']);

        $this->assertTrue(request()->isSecure());
        $this->assertStringStartsWith('https://', URL::current());
    }

    public function test_without_the_header_the_request_stays_plain(): void
    {
        $this->get('http://localhost/up');

        $this->assertFalse(request()->isSecure());
    }

    public function test_assets_are_served_over_https_behind_the_proxy(): void
    {
        $tenant = $this->makeTenant();
        $this->makeService($tenant);

        $host = $tenant->slug.'.localhost';

        $html = $this->get($this->tenantUrl($tenant, '/'), ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->getContent();

        $this->assertStringStartsWith('https://', asset('build/app.css'));
        $this->assertStringNotContainsString('http://'.$host, $html);
    }
}
