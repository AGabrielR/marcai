<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class TlsCheckTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_central_domain_is_allowed(): void
    {
        $this->get('http://localhost/tls-check?domain='.config('app.central_domain'))->assertOk();
    }

    public function test_active_tenant_subdomain_is_allowed(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);

        $this->get('http://localhost/tls-check?domain='.$tenant->slug.'.'.config('app.central_domain'))
            ->assertOk();
    }

    public function test_inactive_tenant_is_refused(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia', 'active' => false]);

        $this->get('http://localhost/tls-check?domain='.$tenant->slug.'.'.config('app.central_domain'))
            ->assertNotFound();
    }

    public function test_unknown_subdomain_is_refused(): void
    {
        $this->get('http://localhost/tls-check?domain=invasor.'.config('app.central_domain'))
            ->assertNotFound();
    }

    public function test_foreign_domain_is_refused(): void
    {
        $this->get('http://localhost/tls-check?domain=phishing-marcai.com')->assertNotFound();
    }
}
