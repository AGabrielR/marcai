<?php

namespace Tests\Feature;

use App\Enums\FulfillmentType;
use App\Enums\QuoteForm;
use App\Enums\QuoteStatus;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class QuoteOrderTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function bakery(): Tenant
    {
        return $this->makeTenant([
            'slug' => 'doces-da-lu',
            'mode' => TenantMode::Produtos,
            'delivery_enabled' => true,
            'delivery_fee' => 15,
            'orders_per_window' => 3,
        ]);
    }

    protected function cake(Tenant $tenant): Service
    {
        return $this->makeService($tenant, 1, ['name' => 'Bolo personalizado', 'price' => null, 'quote_form' => QuoteForm::Bolo]);
    }

    protected function requestCake(Tenant $tenant, Service $cake): QuoteRequest
    {
        Storage::fake('local');

        $this->post($this->tenantUrl($tenant, '/orcamento'), [
            'service_id' => $cake->id,
            'description' => 'Massa de chocolate, recheio de brigadeiro, tema Frozen',
            'details' => ['event_date' => $this->nextWeekday(5), 'occasion' => 'Aniversário', 'guests' => '15 a 30', 'invented' => 'x'],
            'customer_name' => 'Marina Costa',
            'customer_phone' => '(67) 99888-1122',
        ])->assertRedirect();

        return QuoteRequest::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    protected function answer(Tenant $tenant, QuoteRequest $quote, array $data = []): void
    {
        $owner = User::where('tenant_id', $tenant->id)->first() ?? $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/responder"), array_merge(['price' => 280, 'reply' => 'Com topo personalizado.'], $data))
            ->assertSessionHasNoErrors();

        auth()->logout();
    }

    public function test_the_catalog_sends_the_custom_cake_to_the_quote_form_and_the_cart_refuses_it(): void
    {
        $tenant = $this->bakery();
        $cake = $this->cake($tenant);
        $this->makeService($tenant, 1, ['name' => 'Bolo de pote', 'price' => 12]);

        $this->get($this->tenantUrl($tenant))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/Order')
                ->where('products', fn ($products) => collect($products)->firstWhere('name', 'Bolo personalizado')['requires_quote'] === true));

        $this->get($this->tenantUrl($tenant, '/orcamento?servico='.$cake->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/QuoteRequest')
                ->where('isOrder', true)
                ->where('services.0.questions.0.type', 'date'));

        $this->from($this->tenantUrl($tenant))->post($this->tenantUrl($tenant, '/pedido'), [
            'items' => [['service_id' => $cake->id, 'quantity' => 1]],
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Retirada->value,
            'customer_name' => 'Marina Costa',
            'customer_phone' => '(67) 99888-1122',
        ])->assertSessionHasErrors('items');
    }

    public function test_the_request_keeps_the_party_date_and_the_cake_answers(): void
    {
        $tenant = $this->bakery();
        $quote = $this->requestCake($tenant, $this->cake($tenant));

        $this->assertSame(['event_date' => $this->nextWeekday(5), 'occasion' => 'Aniversário', 'guests' => '15 a 30'], $quote->details);
        $this->assertSame(QuoteStatus::Novo, $quote->status);
    }

    public function test_the_owner_answers_only_with_the_price_and_the_customer_picks_a_day_and_delivery(): void
    {
        $tenant = $this->bakery();
        $quote = $this->requestCake($tenant, $this->cake($tenant));
        $date = $this->nextWeekday(3);

        $this->answer($tenant, $quote);
        $quote->refresh();

        $this->assertSame(QuoteStatus::Respondido, $quote->status);
        $this->assertSame(1, $quote->sessions);

        $response = $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code));
        $response
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.is_order', true)
                ->where('quote.delivery.fee', 15)
                ->where('quote.bookable', true));

        $this->from($this->tenantUrl($tenant, '/orcamento/'.$quote->code))
            ->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), [
                'scheduled_date' => $date,
                'start_time' => '10:00',
                'fulfillment' => FulfillmentType::Entrega->value,
            ])->assertSessionHasErrors('delivery_address');

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), [
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'fulfillment' => FulfillmentType::Entrega->value,
            'delivery_address' => 'Rua das Flores, 120',
        ])->assertRedirect('/orcamento/'.$quote->code);

        $order = Appointment::withoutGlobalScope('tenant')->where('quote_request_id', $quote->id)->firstOrFail();

        $this->assertSame(FulfillmentType::Entrega, $order->fulfillment);
        $this->assertSame('Rua das Flores, 120', $order->delivery_address);
        $this->assertSame(295.0, (float) $order->price);
        $this->assertSame(QuoteStatus::Agendado, $quote->refresh()->status);
    }

    public function test_pickup_needs_no_address_and_the_window_limit_still_counts(): void
    {
        $tenant = $this->bakery();
        $cake = $this->cake($tenant);
        $date = $this->nextWeekday(3);

        foreach (range(1, 3) as $i) {
            Appointment::withoutGlobalScope('tenant')->create([
                'tenant_id' => $tenant->id, 'service_id' => $cake->id, 'code' => 'CHEIO'.$i, 'customer_name' => 'Cliente', 'customer_phone' => '(67) 99999-000'.$i,
                'scheduled_date' => $date, 'start_time' => '10:00:00', 'end_time' => '10:30:00', 'slots' => 1, 'status' => 2,
            ]);
        }

        $quote = $this->requestCake($tenant, $cake);
        $this->answer($tenant, $quote);

        $this->from($this->tenantUrl($tenant, '/orcamento/'.$quote->code))
            ->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $date, 'start_time' => '10:00', 'fulfillment' => 1])
            ->assertSessionHasErrors('start_time');

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $date, 'start_time' => '11:00', 'fulfillment' => 1])
            ->assertRedirect('/orcamento/'.$quote->code);

        $order = Appointment::withoutGlobalScope('tenant')->where('quote_request_id', $quote->id)->firstOrFail();
        $this->assertSame(FulfillmentType::Retirada, $order->fulfillment);
        $this->assertSame(280.0, (float) $order->price);
    }

    public function test_a_products_business_can_use_the_cake_form_but_not_the_tattoo_one(): void
    {
        $tenant = $this->bakery();
        $owner = $this->makeOwner($tenant);
        $base = ['slots' => 1, 'color' => '#C2410C', 'active' => true];

        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/servicos'), ['name' => 'Bolo do seu jeito', 'quote_form' => QuoteForm::Bolo->value] + $base)->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/servicos'), ['name' => 'Tattoo', 'quote_form' => QuoteForm::Tatuagem->value] + $base)->assertSessionHasNoErrors();

        $services = Service::withoutGlobalScope('tenant')->get()->keyBy('name');
        $this->assertSame(QuoteForm::Bolo, $services['Bolo do seu jeito']->quote_form);
        $this->assertNull($services['Tattoo']->quote_form);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/servicos/novo'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('quoteForms', fn ($forms) => collect($forms)->pluck('value')->all() === [1, 3]));
    }
}
