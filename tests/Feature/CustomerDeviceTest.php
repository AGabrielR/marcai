<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\RecurrenceFrequency;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\CustomerDeviceService;
use App\Services\CustomerService;
use App\Support\TenantContext;
use App\Support\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class CustomerDeviceTest extends TenantTestCase
{
    use RefreshDatabase;

    protected int $hour = 9;

    protected int $day = 0;

    protected function book(Tenant $tenant, Service $service, ?string $token = null, array $extra = []): TestResponse
    {
        app(TenantContext::class)->forget();

        $request = $token ? $this->withCookie(CustomerDeviceService::COOKIE, $token) : $this;

        $response = $request->post($this->tenantUrl($tenant, '/agendar'), array_merge([
            'service_id' => $service->id,
            'scheduled_date' => now()->addDays(3 + intdiv($this->day, 8))->toDateString(),
            'start_time' => sprintf('%02d:00', 9 + ($this->day++ % 8)),
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(67) 99999-0001',
            'customer_email' => 'juliana@exemplo.com',
        ], $extra));

        $response->assertRedirect()->assertSessionHasNoErrors();

        return $response;
    }

    protected function token(TestResponse $response): string
    {
        $cookie = $response->getCookie(CustomerDeviceService::COOKIE);

        $this->assertNotNull($cookie, 'o cookie do aparelho não foi emitido');

        return $cookie->getValue();
    }

    protected function home(Tenant $tenant, ?string $token): TestResponse
    {
        app(TenantContext::class)->forget();

        $request = $token ? $this->withCookie(CustomerDeviceService::COOKIE, $token) : $this;

        return $request->get($this->tenantUrl($tenant));
    }

    protected function returning(Tenant $tenant, ?string $token): ?array
    {
        return $this->home($tenant, $token)->viewData('page')['props']['returning'] ?? null;
    }

    public function test_a_public_booking_issues_a_secure_device_cookie_and_stores_only_the_hash(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $response = $this->book($tenant, $service);
        $cookie = $response->getCookie(CustomerDeviceService::COOKIE);
        $token = $cookie->getValue();

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertNull($cookie->getDomain());
        $this->assertEqualsWithDelta(now()->addDays(180)->timestamp, $cookie->getExpiresTime(), 120);

        $device = CustomerDevice::firstOrFail();

        $this->assertSame(hash('sha256', $token), $device->token_hash);
        $this->assertFalse($device->trusted);
        $this->assertDatabaseMissing('customer_devices', ['token_hash' => $token]);
        $this->assertSame($device->id, Appointment::withoutGlobalScope('tenant')->firstOrFail()->customer_device_id);
    }

    public function test_a_public_order_issues_the_cookie_too(): void
    {
        $tenant = $this->makeTenant(['mode' => TenantMode::Produtos, 'orders_per_window' => 5]);
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);

        $response = $this->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $cookie->id, 'quantity' => 2]],
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Retirada->value,
            'customer_name' => 'Juliana Prado',
            'customer_phone' => '(67) 99999-0001',
        ])->assertRedirect();

        $this->token($response);
        $this->assertSame(1, CustomerDevice::count());
    }

    public function test_a_panel_booking_never_issues_a_token(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $response = $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Cliente do Balcão',
                'customer_phone' => '(67) 99999-0001',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 1,
            ])
            ->assertRedirect();

        $this->assertNull($response->getCookie(CustomerDeviceService::COOKIE));
        $this->assertSame(0, CustomerDevice::count());
        $this->assertNull(Appointment::withoutGlobalScope('tenant')->firstOrFail()->customer_device_id);
    }

    public function test_a_new_visitor_sees_no_shortcut(): void
    {
        $tenant = $this->makeTenant();
        $this->makeService($tenant);

        $this->home($tenant, null)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PublicSite/Booking')
            ->where('returning', null)
            ->where('claimPending', false));
    }

    public function test_the_device_gets_the_last_one_and_the_usual_one(): void
    {
        $tenant = $this->makeTenant();
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte', 'price' => 40]);
        $barba = $this->makeService($tenant, 1, ['name' => 'Barba', 'price' => 30]);

        $token = $this->token($this->book($tenant, $corte));
        $this->book($tenant, $corte, $token);
        $this->book($tenant, $barba, $token);

        $returning = $this->returning($tenant, $token);

        $this->assertSame('Juliana', $returning['first_name']);
        $this->assertSame(['last', 'usual'], array_column($returning['shortcuts'], 'kind'));
        $this->assertSame('Barba', $returning['shortcuts'][0]['service']['name']);
        $this->assertSame('Corte', $returning['shortcuts'][1]['service']['name']);
        $this->assertSame(1, CustomerDevice::count());
    }

    public function test_the_usual_one_needs_two_times_and_must_differ_from_the_last(): void
    {
        $tenant = $this->makeTenant();
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $barba = $this->makeService($tenant, 1, ['name' => 'Barba']);

        $token = $this->token($this->book($tenant, $corte));
        $this->book($tenant, $barba, $token);

        $this->assertSame(['last'], array_column($this->returning($tenant, $token)['shortcuts'], 'kind'));

        $this->book($tenant, $barba, $token);

        $this->assertSame(['last'], array_column($this->returning($tenant, $token)['shortcuts'], 'kind'));
    }

    public function test_cancelled_appointments_do_not_count(): void
    {
        $tenant = $this->makeTenant();
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $barba = $this->makeService($tenant, 1, ['name' => 'Barba']);

        $token = $this->token($this->book($tenant, $corte));
        $this->book($tenant, $barba, $token);

        Appointment::withoutGlobalScope('tenant')->where('service_id', $barba->id)->update(['status' => AppointmentStatus::Cancelado->value]);

        $this->assertSame('Corte', $this->returning($tenant, $token)['shortcuts'][0]['service']['name']);
    }

    public function test_a_cookie_from_another_business_is_ignored(): void
    {
        $barbearia = $this->makeTenant(['slug' => 'barbearia']);
        $salao = $this->makeTenant(['slug' => 'salao']);
        $token = $this->token($this->book($barbearia, $this->makeService($barbearia)));
        $this->makeService($salao);

        $this->assertNull($this->returning($salao, $token));
        $this->assertNull(app(CustomerDeviceService::class)->recognize($salao, $token));

        app(TenantContext::class)->forget();
        $this->withCookie(CustomerDeviceService::COOKIE, $token)->post($this->tenantUrl($salao, '/este-aparelho/esquecer'));

        $this->assertSame(1, CustomerDevice::count());
        $this->assertNotNull($this->returning($barbearia, $token));
    }

    public function test_forgotten_expired_or_removed_customer_tokens_are_ignored(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $forgotten = $this->token($this->book($tenant, $service));
        $response = $this->withCookie(CustomerDeviceService::COOKIE, $forgotten)
            ->post($this->tenantUrl($tenant, '/este-aparelho/esquecer'));
        $response->assertRedirect();
        $this->assertTrue($response->getCookie(CustomerDeviceService::COOKIE, false)->isCleared());
        $this->assertNull($this->returning($tenant, $forgotten));
        $this->assertSame(0, CustomerDevice::count());

        $expired = $this->token($this->book($tenant, $service));
        CustomerDevice::query()->update(['expires_at' => now()->subMinute()]);
        $this->assertNull($this->returning($tenant, $expired));

        CustomerDevice::query()->delete();
        $removed = $this->token($this->book($tenant, $service));
        app(TenantContext::class)->set($tenant);
        app(CustomerService::class)->delete(Customer::firstOrFail());
        app(TenantContext::class)->forget();

        $this->assertSame(0, CustomerDevice::count());
        $this->assertNull($this->returning($tenant, $removed));
    }

    public function test_typing_someone_elses_phone_never_reveals_their_history(): void
    {
        $tenant = $this->makeTenant();
        $coloracao = $this->makeService($tenant, 1, ['name' => 'Coloração Secreta']);
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);

        $this->actingAs($this->makeOwner($tenant));

        foreach ([1, 2] as $week) {
            $this->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $coloracao->id,
                'scheduled_date' => now()->addDays(10 + $week)->toDateString(),
                'start_time' => '10:00',
                'customer_name' => 'Juliana Verdadeira',
                'customer_phone' => '(67) 99999-0001',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 1,
            ])->assertSessionHasNoErrors();
        }

        auth()->logout();

        $token = $this->token($this->book($tenant, $corte, null, ['customer_name' => 'Estranho']));

        $response = $this->home($tenant, $token);
        $returning = $response->viewData('page')['props']['returning'];

        $this->assertSame('Estranho', $returning['first_name']);
        $this->assertSame(['Corte'], array_map(fn ($item) => $item['service']['name'], $returning['shortcuts']));
        $this->assertStringNotContainsString('Coloração Secreta', $response->getContent());
        $this->assertStringNotContainsString('Verdadeira', $response->getContent());
        $this->assertStringNotContainsString('99999', $response->getContent());
    }

    public function test_the_payload_carries_no_phone_email_or_history(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'professionals_enabled' => true]);
        $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Centro']);
        Location::factory()->create(['tenant_id' => $tenant->id]);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos']);
        Professional::factory()->create(['tenant_id' => $tenant->id]);
        $service = $this->makeService($tenant, 1, ['name' => 'Corte', 'price' => 45]);

        $token = $this->token($this->book($tenant, $service, null, [
            'location_id' => $location->id,
            'professional_id' => $marcos->id,
            'notes' => 'alergia a produto X',
        ]));

        $returning = $this->returning($tenant, $token);
        $json = json_encode($returning);

        $this->assertSame(['first_name', 'shortcuts'], array_keys($returning));
        $this->assertSame(['kind', 'service', 'professional', 'location', 'warnings'], array_keys($returning['shortcuts'][0]));
        $this->assertSame(['id' => $marcos->id, 'name' => 'Marcos'], $returning['shortcuts'][0]['professional']);
        $this->assertSame(['id' => $location->id, 'name' => 'Centro'], $returning['shortcuts'][0]['location']);
        $this->assertStringNotContainsString('99999', $json);
        $this->assertStringNotContainsString('juliana@exemplo.com', $json);
        $this->assertStringNotContainsString('Alves', $json);
        $this->assertStringNotContainsString('alergia', $json);
        $this->assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}/', $json);
    }

    public function test_the_price_is_always_todays(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant, 1, ['price' => 40]);
        $token = $this->token($this->book($tenant, $service));

        $service->update(['price' => 55]);

        $this->assertEquals(55, $this->returning($tenant, $token)['shortcuts'][0]['service']['price']);
    }

    public function test_an_inactive_service_removes_the_shortcut(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $token = $this->token($this->book($tenant, $service));

        $service->update(['active' => false]);

        $this->assertNull($this->returning($tenant, $token));
    }

    public function test_inactive_professional_or_location_drop_out_with_a_warning(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'professionals_enabled' => true]);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Centro']);
        Location::factory()->create(['tenant_id' => $tenant->id]);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos']);
        Professional::factory()->create(['tenant_id' => $tenant->id]);
        $service = $this->makeService($tenant, 1, ['name' => 'Corte']);

        $token = $this->token($this->book($tenant, $service, null, ['location_id' => $centro->id, 'professional_id' => $marcos->id]));

        $marcos->update(['active' => false]);
        $centro->update(['active' => false]);

        $shortcut = $this->returning($tenant, $token)['shortcuts'][0];

        $this->assertSame('Corte', $shortcut['service']['name']);
        $this->assertNull($shortcut['professional']);
        $this->assertNull($shortcut['location']);
        $this->assertContains('Marcos não está mais disponível.', $shortcut['warnings']);
        $this->assertContains('Centro não está mais disponível.', $shortcut['warnings']);
    }

    public function test_the_professional_catalog_and_units_are_respected(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'professionals_enabled' => true]);
        $centro = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Centro']);
        $bairro = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Bairro']);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos']);
        Professional::factory()->create(['tenant_id' => $tenant->id]);
        $corte = $this->makeService($tenant, 1, ['name' => 'Corte']);
        $barba = $this->makeService($tenant, 1, ['name' => 'Barba']);

        $token = $this->token($this->book($tenant, $corte, null, ['location_id' => $centro->id, 'professional_id' => $marcos->id]));

        $marcos->services()->sync([$barba->id]);
        $shortcut = $this->returning($tenant, $token)['shortcuts'][0];
        $this->assertNull($shortcut['professional']);
        $this->assertContains('Marcos não faz mais Corte.', $shortcut['warnings']);

        $marcos->services()->sync([]);
        $marcos->locations()->sync([$bairro->id]);
        $shortcut = $this->returning($tenant, $token)['shortcuts'][0];
        $this->assertNull($shortcut['professional']);
        $this->assertContains('Marcos não atende mais em Centro.', $shortcut['warnings']);

        $marcos->locations()->sync([]);
        $this->assertSame('Marcos', $this->returning($tenant, $token)['shortcuts'][0]['professional']['name']);
    }

    public function test_products_repeat_the_cart_with_quantities_and_drop_what_is_gone(): void
    {
        $tenant = $this->makeTenant(['mode' => TenantMode::Produtos, 'orders_per_window' => 20]);
        $cookie = $this->makeService($tenant, 1, ['name' => 'Cookie', 'price' => 12]);
        $bolo = $this->makeService($tenant, 1, ['name' => 'Bolo', 'price' => 50]);
        $date = $this->nextWeekday();

        $order = fn (array $items, ?string $token = null) => ($token ? $this->withCookie(CustomerDeviceService::COOKIE, $token) : $this)
            ->post($this->tenantUrl($tenant, '/pedido'), [
                'items' => $items,
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'fulfillment' => FulfillmentType::Retirada->value,
                'customer_name' => 'Juliana Prado',
                'customer_phone' => '(67) 99999-0001',
            ]);

        $token = $this->token($order([['service_id' => $cookie->id, 'quantity' => 2], ['service_id' => $bolo->id, 'quantity' => 1]]));
        $order([['service_id' => $bolo->id, 'quantity' => 1], ['service_id' => $cookie->id, 'quantity' => 2]], $token);
        $order([['service_id' => $cookie->id, 'quantity' => 6]], $token);

        $returning = $this->returning($tenant, $token);

        $this->assertSame(['last', 'usual'], array_column($returning['shortcuts'], 'kind'));
        $this->assertSame([['id' => $cookie->id, 'name' => 'Cookie', 'price' => '12.00', 'quantity' => 6]], array_map(
            fn ($item) => ['id' => $item['id'], 'name' => $item['name'], 'price' => (string) $item['price'], 'quantity' => $item['quantity']],
            $returning['shortcuts'][0]['items']
        ));
        $this->assertEqualsCanonicalizing(
            [[$cookie->id, 2], [$bolo->id, 1]],
            array_map(fn ($item) => [$item['id'], $item['quantity']], $returning['shortcuts'][1]['items'])
        );

        $bolo->update(['active' => false]);
        $usual = $this->returning($tenant, $token)['shortcuts'][1];
        $this->assertSame([$cookie->id], array_column($usual['items'], 'id'));
        $this->assertContains('Bolo não está mais disponível.', $usual['warnings']);

        $cookie->update(['active' => false]);
        $this->assertNull($this->returning($tenant, $token));
    }

    public function test_the_confirmation_says_the_device_is_remembered_only_to_that_device(): void
    {
        $tenant = $this->makeTenant();
        $token = $this->token($this->book($tenant, $this->makeService($tenant)));
        $code = Appointment::withoutGlobalScope('tenant')->firstOrFail()->code;

        app(TenantContext::class)->forget();
        $this->withCookie(CustomerDeviceService::COOKIE, $token)
            ->get($this->tenantUrl($tenant, "/agendamento/{$code}"))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('remembered', true));

        app(TenantContext::class)->forget();
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->get($this->tenantUrl($tenant, "/agendamento/{$code}"))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('remembered', false));
    }

    public function test_booking_again_with_another_phone_replaces_the_device_memory(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $first = $this->token($this->book($tenant, $service));
        $second = $this->token($this->book($tenant, $service, $first, ['customer_name' => 'Marcos Lima', 'customer_phone' => '(67) 99111-2222']));

        $this->assertNotSame($first, $second);
        $this->assertSame(1, CustomerDevice::count());
        $this->assertNull($this->returning($tenant, $first));
        $this->assertSame('Marcos', $this->returning($tenant, $second)['first_name']);
    }

    public function test_the_personal_link_recognizes_the_device_once(): void
    {
        $tenant = $this->makeTenant(['whatsapp_template' => 'Oi {cliente}! Para agendar de novo: {atalho}']);
        $service = $this->makeService($tenant, 1, ['name' => 'Coloração']);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/agendamentos'), [
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Juliana Alves',
                'customer_phone' => '(67) 99999-0001',
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 1,
            ])->assertSessionHasNoErrors();
        auth()->logout();

        $appointment = Appointment::withoutGlobalScope('tenant')->with('tenant')->firstOrFail();
        $message = WhatsAppMessage::forAppointment($appointment);

        $this->assertMatchesRegularExpression('#http://barbearia\.localhost/atalho/\d+\?#', $message);
        $link = substr($message, strpos($message, 'http://'));
        $path = substr($link, strlen('http://barbearia.localhost'));

        app(TenantContext::class)->forget();
        $this->get($this->tenantUrl($tenant, $path))->assertRedirect('/');

        app(TenantContext::class)->forget();
        $this->get($this->tenantUrl($tenant))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('claimPending', true)
            ->where('returning', null));

        app(TenantContext::class)->forget();
        $claim = $this->post($this->tenantUrl($tenant, '/atalho/confirmar'))->assertRedirect('/');
        $token = $this->token($claim);

        $this->assertTrue(CustomerDevice::firstOrFail()->trusted);
        $returning = $this->returning($tenant, $token);
        $this->assertSame('Juliana', $returning['first_name']);
        $this->assertSame('Coloração', $returning['shortcuts'][0]['service']['name']);

        app(TenantContext::class)->forget();
        $this->get($this->tenantUrl($tenant, $path));
        app(TenantContext::class)->forget();
        $again = $this->post($this->tenantUrl($tenant, '/atalho/confirmar'));

        $this->assertNull($again->getCookie(CustomerDeviceService::COOKIE));
        $this->assertSame(1, CustomerDevice::count());
    }

    public function test_a_tampered_or_foreign_personal_link_does_nothing(): void
    {
        $barbearia = $this->makeTenant(['slug' => 'barbearia']);
        $salao = $this->makeTenant(['slug' => 'salao']);
        $customer = Customer::factory()->create(['tenant_id' => $barbearia->id, 'phone' => '67999990001']);

        $path = URL::temporarySignedRoute(
            'shortcut.link',
            now()->addDays(30),
            ['customer' => $customer->id, 'v' => 0],
            false
        );

        app(TenantContext::class)->forget();
        $this->get($this->tenantUrl($salao, $path))->assertRedirect('/');
        app(TenantContext::class)->forget();
        $this->assertNull($this->post($this->tenantUrl($salao, '/atalho/confirmar'))->getCookie(CustomerDeviceService::COOKIE));

        app(TenantContext::class)->forget();
        $this->get($this->tenantUrl($barbearia, str_replace('v=0', 'v=1', $path)))->assertRedirect('/');
        app(TenantContext::class)->forget();
        $this->get($this->tenantUrl($barbearia))->assertInertia(fn (AssertableInertia $page) => $page->where('claimPending', false));

        $this->travel(31)->days();
        app(TenantContext::class)->forget();
        $this->get($this->tenantUrl($barbearia, $path));
        app(TenantContext::class)->forget();
        $this->assertNull($this->post($this->tenantUrl($barbearia, '/atalho/confirmar'))->getCookie(CustomerDeviceService::COOKIE));

        $this->assertSame(0, CustomerDevice::count());
    }

    public function test_the_new_placeholder_lives_in_every_place(): void
    {
        $this->assertArrayHasKey('{atalho}', WhatsAppMessage::PLACEHOLDERS);

        $tenant = $this->makeTenant(['whatsapp_template' => 'Oi {cliente} {atalho}']);
        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'customer_name' => 'Sem Cadastro',
        ]);

        $this->assertSame('Oi Sem Cadastro', WhatsAppMessage::forAppointment($appointment->load('tenant')));

        $this->assertArrayHasKey('{atalho}', WhatsAppMessage::ORDER_PLACEHOLDERS);
        $this->assertArrayHasKey('{atalho}', WhatsAppMessage::exampleValues($tenant));

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/configuracoes'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('whatsappPlaceholders', fn ($items) => collect($items)->contains('token', '{atalho}'))
                ->where('whatsappExample', fn ($values) => str_contains($values['{atalho}'], '/atalho/')));
    }

    public function test_the_placeholder_costs_nothing_when_unused(): void
    {
        $tenant = $this->makeTenant();
        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
        ]);

        $this->assertStringNotContainsString('/atalho/', WhatsAppMessage::forAppointment($appointment->load('tenant')));
    }

    public function test_purge_removes_expired_devices_and_those_of_removed_customers(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->token($this->book($tenant, $service));
        CustomerDevice::query()->update(['expires_at' => now()->subDay()]);

        $this->token($this->book($tenant, $service, null, ['customer_phone' => '(67) 99111-2222']));
        $kept = CustomerDevice::query()->latest('id')->firstOrFail();

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertSame([$kept->id], CustomerDevice::pluck('id')->all());
    }
}
