<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class LegacySessionCookieTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function legacyCookie($response, string $name)
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name && $cookie->getDomain() === '.marcaionline.com.br') {
                return $cookie;
            }
        }

        return null;
    }

    public function test_it_does_nothing_when_no_legacy_domain_is_configured(): void
    {
        config(['session.legacy_domain' => null]);

        $response = $this->get('/login');

        $this->assertNull($this->legacyCookie($response, config('session.cookie')));
    }

    public function test_it_expires_the_session_cookie_of_the_old_domain(): void
    {
        config(['session.legacy_domain' => '.marcaionline.com.br']);

        $response = $this->get('/login');
        $cookie = $this->legacyCookie($response, config('session.cookie'));

        $this->assertNotNull($cookie, 'O cookie do dominio antigo deveria ser apagado.');
        $this->assertLessThan(time(), $cookie->getExpiresTime(), 'A expiracao e o que apaga o cookie no navegador.');
    }

    public function test_it_also_expires_the_csrf_cookie_of_the_old_domain(): void
    {
        config(['session.legacy_domain' => '.marcaionline.com.br']);

        $cookie = $this->legacyCookie($this->get('/login'), 'XSRF-TOKEN');

        $this->assertNotNull($cookie);
        $this->assertFalse($cookie->isHttpOnly(), 'O XSRF-TOKEN precisa ser legivel pelo javascript.');
    }

    public function test_the_current_host_only_cookie_is_left_alone(): void
    {
        config(['session.legacy_domain' => '.marcaionline.com.br']);

        $response = $this->get('/login');

        $kept = collect($response->headers->getCookies())
            ->first(fn ($c) => $c->getName() === config('session.cookie') && $c->getDomain() === null);

        $this->assertNotNull($kept, 'O cookie por host nao pode ser apagado junto.');
        $this->assertNotSame('', (string) $kept->getValue());
    }
}
