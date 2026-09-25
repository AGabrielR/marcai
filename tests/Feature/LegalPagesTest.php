<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class LegalPagesTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_the_pages_open_on_the_central_domain(): void
    {
        $this->get('/termos')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Legal/Terms'));
        $this->get('/privacidade')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Legal/Privacy'));
    }

    public function test_the_pages_open_on_a_client_subdomain_too(): void
    {
        $tenant = $this->makeTenant();

        $this->get($this->tenantUrl($tenant, '/privacidade'))->assertOk();
        $this->get($this->tenantUrl($tenant, '/termos'))->assertOk();
    }

    public function test_an_unfilled_document_is_simply_left_out(): void
    {
        config(['app.legal.document' => null, 'app.legal.entity' => null]);

        $this->get('/privacidade')->assertInertia(
            fn (AssertableInertia $p) => $p
                ->where('legal.document', null)
                ->where('legal.entity', config('app.contact_name'))
        );
    }

    public function test_the_configured_identity_reaches_the_page(): void
    {
        config(['app.legal.entity' => 'Fulano ME', 'app.legal.document' => '00.000.000/0001-00']);

        $this->get('/termos')->assertInertia(
            fn (AssertableInertia $p) => $p
                ->where('legal.entity', 'Fulano ME')
                ->where('legal.document', '00.000.000/0001-00')
        );
    }
}
