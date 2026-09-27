<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Support\ErrorReportScrubber;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;
use Tests\TenantTestCase;

class ErrorMonitoringTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_the_sdk_never_collects_personal_data_on_its_own(): void
    {
        $this->assertFalse(config('sentry.send_default_pii'));
        $this->assertSame('never', config('sentry.max_request_body_size'));
        $this->assertTrue(is_callable(config('sentry.before_send')));
        $this->assertTrue(is_callable(config('sentry.before_breadcrumb')));
    }

    public function test_the_request_keeps_only_method_and_url_without_query(): void
    {
        $event = Event::createEvent();
        $event->setRequest([
            'url' => 'https://barbearia.marcaionline.com.br/painel/clientes?search=Juliana',
            'method' => 'POST',
            'query_string' => 'search=Juliana',
            'data' => ['customer_name' => 'Juliana Alves', 'customer_phone' => '(67) 99999-0001'],
            'cookies' => ['marcai-session' => 'segredo'],
            'headers' => ['referer' => ['https://barbearia.marcaionline.com.br/painel/clientes?search=Juliana']],
        ]);

        $request = ErrorReportScrubber::scrub($event)->getRequest();

        $this->assertSame(['method' => 'POST', 'url' => 'https://barbearia.marcaionline.com.br/painel/clientes'], $request);
    }

    public function test_sql_email_and_phone_are_removed_from_error_messages(): void
    {
        $event = Event::createEvent();
        $event->setExceptions([new ExceptionDataBag(new \RuntimeException(
            "SQLSTATE[23000]: Duplicate entry '67999990001' (Connection: mysql, SQL: insert into customers (name, phone, email) values (Juliana Alves, 67999990001, juliana@exemplo.com))"
        ))]);
        $event->setMessage('Falha ao avisar juliana@exemplo.com no (67) 99999-0001 e no 6799990002');

        $scrubbed = ErrorReportScrubber::scrub($event);
        $text = $scrubbed->getExceptions()[0]->getValue().' '.$scrubbed->getMessage();

        $this->assertStringContainsString('SQL: [removido]', $text);
        $this->assertStringNotContainsString('Juliana', $text);
        $this->assertStringNotContainsString('juliana@exemplo.com', $text);
        $this->assertStringNotContainsString('99999', $text);
        $this->assertStringNotContainsString('6799990002', $text);
    }

    public function test_breadcrumbs_lose_query_strings_and_contact_data(): void
    {
        $breadcrumb = ErrorReportScrubber::breadcrumb(new Breadcrumb(
            Breadcrumb::LEVEL_INFO,
            Breadcrumb::TYPE_HTTP,
            'http',
            'Enviado para juliana@exemplo.com',
            ['url' => '/painel/clientes?search=67999990001', 'status_code' => 200]
        ));

        $this->assertSame('Enviado para [e-mail]', $breadcrumb->getMessage());
        $this->assertSame('/painel/clientes', $breadcrumb->getMetadata()['url']);
        $this->assertSame(200, $breadcrumb->getMetadata()['status_code']);
    }

    public function test_the_account_is_identified_only_by_id_with_tenant_and_role_tags(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant, ['email' => 'dono@exemplo.com']);
        app(TenantContext::class)->set($tenant);
        $this->actingAs($owner);

        $event = Event::createEvent();
        $event->setUser(new UserDataBag($owner->id, 'dono@exemplo.com', '10.0.0.1', 'Dono'));

        $scrubbed = ErrorReportScrubber::scrub($event);

        $this->assertSame($owner->id, $scrubbed->getUser()->getId());
        $this->assertNull($scrubbed->getUser()->getEmail());
        $this->assertNull($scrubbed->getUser()->getIpAddress());
        $this->assertNull($scrubbed->getUser()->getUsername());
        $this->assertSame($tenant->slug, $scrubbed->getTags()['tenant']);
        $this->assertSame(UserRole::Cliente->label(), $scrubbed->getTags()['role']);
    }

    public function test_the_browser_gets_no_monitoring_config_without_a_dsn(): void
    {
        config(['services.sentry_frontend.dsn' => null]);

        $this->get('http://localhost/login')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sentry', null));
    }

    public function test_the_browser_gets_the_frontend_dsn_and_the_tenant(): void
    {
        $tenant = $this->makeTenant();
        config(['services.sentry_frontend.dsn' => 'https://chave-publica@o0.ingest.sentry.io/1']);

        $this->get($this->tenantUrl($tenant, '/login'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sentry.dsn', 'https://chave-publica@o0.ingest.sentry.io/1')
                ->where('sentry.tenant', $tenant->slug));
    }

    public function test_the_privacy_policy_mentions_monitoring_only_when_it_is_on(): void
    {
        config(['sentry.dsn' => null, 'services.sentry_frontend.dsn' => null]);

        $this->get('http://localhost/privacidade')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('legal.error_monitoring', false));

        config(['services.sentry_frontend.dsn' => 'https://chave-publica@o0.ingest.sentry.io/1']);

        $this->get('http://localhost/privacidade')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('legal.error_monitoring', true));
    }
}
