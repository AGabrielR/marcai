<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentGateway;
use App\Enums\QuoteForm;
use App\Enums\QuoteStatus;
use App\Events\PixReceived;
use App\Events\QuoteAlert;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class QuoteOnlineDepositTest extends TenantTestCase
{
    use RefreshDatabase;

    protected bool $paid = false;

    protected int $cancelled = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.online' => true, 'payments.tenants' => ['*']]);
        Event::fake([QuoteAlert::class, PixReceived::class]);

        Http::fake(function (ClientRequest $request) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_ends_with($url, '/cancel')) {
                $this->cancelled++;

                return Http::response(['status' => 'canceled']);
            }

            if ($request->method() === 'POST' && str_ends_with($url, '/v1/orders')) {
                return Http::response([
                    'id' => 'ORD01SINAL',
                    'status' => 'action_required',
                    'transactions' => ['payments' => [['payment_method' => ['qr_code' => '00020126580014br.gov.bcb.pixSINAL']]]],
                ], 201);
            }

            if (str_contains($url, '/v1/orders/ORD01SINAL')) {
                return Http::response([
                    'id' => 'ORD01SINAL',
                    'status' => $this->paid ? 'processed' : 'action_required',
                    'total_amount' => '150.00',
                    'transactions' => ['payments' => [['reference_id' => 'x', 'payment_method' => ['ticket_url' => 'https://www.mercadopago.com.br/payments/777/ticket']]]],
                ]);
            }

            if (str_contains($url, '/v1/payments/777')) {
                return Http::response(['fee_details' => [['amount' => 1.49]]]);
            }

            return Http::response([], 404);
        });
    }

    protected function studio(bool $connected = true): array
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true, 'quote_deposit_hours' => 24]);

        if ($connected) {
            $tenant->forceFill([
                'payment_gateway' => PaymentGateway::MercadoPago,
                'payment_credentials' => ['access_token' => 'APP_USR-valido-1234567890'],
                'payment_account_label' => 'ESTUDIO',
            ])->save();
        }

        $service = $this->makeService($tenant, attributes: ['name' => 'Tatuagem sob medida', 'price' => null, 'quote_form' => QuoteForm::Tatuagem]);

        return [$tenant->refresh(), $service];
    }

    protected function quoteFor(Tenant $tenant, Service $service, array $answer = []): QuoteRequest
    {
        $this->post($this->tenantUrl($tenant, '/orcamento'), [
            'service_id' => $service->id,
            'description' => 'Uma rosa em traço fino',
            'details' => ['body_part' => 'Antebraço', 'size' => '10 a 20 cm', 'color' => 'Preto e cinza'],
            'customer_name' => 'Camila Souza',
            'customer_phone' => '(67) 99999-0000',
        ])->assertRedirect();

        $quote = QuoteRequest::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
        $owner = User::where('tenant_id', $tenant->id)->first() ?? $this->makeOwner($tenant);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/responder"), array_merge([
            'price' => 900,
            'duration_minutes' => 240,
            'sessions' => 1,
            'deposit' => 150,
        ], $answer))->assertSessionHasNoErrors();
        auth()->logout();

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(3), 'start_time' => '09:00'])
            ->assertRedirect('/orcamento/'.$quote->code);

        return $quote->fresh();
    }

    public function test_with_the_account_connected_the_deposit_is_an_automatic_pix_confirmed_on_its_own(): void
    {
        [$tenant, $service] = $this->studio();
        $quote = $this->quoteFor($tenant, $service);

        $this->assertSame(QuoteStatus::AguardandoSinal, $quote->status);

        $this->get($this->tenantUrl($tenant, "/orcamento/{$quote->code}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.deposit_mode', 'automatic')
                ->where('quote.pix_key', null)
                ->where('quote.deposit_payment.state', 'open'));

        $this->postJson($this->tenantUrl($tenant, "/orcamento/{$quote->code}/sinal/pix"))
            ->assertOk()
            ->assertJsonPath('payment.pix.amount', 150);

        Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/v1/orders')
            && $request['external_reference'] === "quote-{$quote->id}"
            && $request['total_amount'] === '150.00');

        $this->paid = true;
        $this->travel(20)->seconds();

        $this->getJson($this->tenantUrl($tenant, "/orcamento/{$quote->code}/sinal/situacao"))->assertJsonPath('payment.state', 'paid');

        $quote->refresh();
        $this->assertNotNull($quote->deposit_paid_at);
        $this->assertNull($quote->deposit_confirmed_by_id);
        $this->assertNotSame(QuoteStatus::AguardandoSinal, $quote->status);

        $appointment = Appointment::withoutGlobalScope('tenant')->where('quote_request_id', $quote->id)->firstOrFail();
        $this->assertSame(AppointmentStatus::Confirmado, $appointment->status);
        $this->assertSame('150.00', $appointment->deposit_paid);
        $this->assertNull($appointment->paid_at);

        Event::assertDispatched(PixReceived::class, fn ($event) => $event->title === 'Pix recebido: sinal');
    }

    public function test_the_deposit_can_go_to_the_tattoo_artist_own_key(): void
    {
        [$tenant, $service] = $this->studio();
        $rafa = Professional::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Rafa',
            'active' => true,
            'deposit_to_self' => true,
            'pix_key' => 'rafa@tatuador.com',
            'pix_name' => 'Rafael Lima',
        ]);

        $quote = $this->quoteFor($tenant, $service, ['professional_id' => $rafa->id]);

        $this->get($this->tenantUrl($tenant, "/orcamento/{$quote->code}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.deposit_mode', 'professional')
                ->where('quote.pix_key', 'rafa@tatuador.com')
                ->where('quote.pix_name', 'Rafael Lima')
                ->where('quote.deposit_payment', null));

        $this->postJson($this->tenantUrl($tenant, "/orcamento/{$quote->code}/sinal/pix"))->assertStatus(422);
        Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), '/v1/orders'));
    }

    public function test_without_the_account_the_studio_key_and_receipt_stay_as_before(): void
    {
        [$tenant, $service] = $this->studio(connected: false);
        $tenant->forceFill(['pix_key' => 'estudio@exemplo.com'])->save();
        $quote = $this->quoteFor($tenant, $service);

        $this->get($this->tenantUrl($tenant, "/orcamento/{$quote->code}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.deposit_mode', 'studio')
                ->where('quote.pix_key', 'estudio@exemplo.com'));
    }

    public function test_a_late_deposit_releases_the_slot_and_cancels_the_pix(): void
    {
        [$tenant, $service] = $this->studio();
        $quote = $this->quoteFor($tenant, $service);
        $this->postJson($this->tenantUrl($tenant, "/orcamento/{$quote->code}/sinal/pix"))->assertOk();

        $this->travel(25)->hours();
        $this->assertSame(1, app(QuoteService::class)->expireDeposits());

        $this->assertSame(QuoteStatus::Respondido, $quote->fresh()->status);
        $this->assertSame(1, $this->cancelled);
    }

    public function test_a_tattoo_artist_receiving_on_their_own_needs_a_key(): void
    {
        [$tenant] = $this->studio();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/profissionais'), [
            'name' => 'Rafa',
            'color' => '#0D9488',
            'active' => true,
            'deposit_to_self' => true,
            'pix_key' => '',
        ])->assertSessionHasErrors('pix_key');
    }
}
