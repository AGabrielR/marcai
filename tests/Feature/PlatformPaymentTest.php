<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\User;
use App\Services\BillingService;
use App\Services\PlatformPaymentService;
use App\Services\SubscriptionChargeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PlatformPaymentTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.platform.access_token' => 'APP_USR-plataforma', 'payments.platform.early_discount_percent' => 5, 'app.url' => 'http://localhost']);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 09:00:00'));
    }

    protected function charge(BillingCycle $cycle = BillingCycle::Mensal): SubscriptionCharge
    {
        $plan = Plan::create(['name' => 'Essencial', 'slug' => 'essencial', 'price' => 59, 'commission' => 20, 'active' => true]);
        $tenant = $this->makeTenant(['slug' => 'studio', 'name' => 'Studio']);
        $this->makeOwner($tenant);

        $subscription = app(BillingService::class)->create([
            'tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::Inadimplente->value,
            'cycle' => $cycle->value, 'started_on' => $cycle === BillingCycle::Anual ? '2026-10-01' : '2026-08-15',
        ]);

        app(SubscriptionChargeService::class)->generateCurrent();

        return SubscriptionCharge::query()->where('subscription_id', $subscription->id)->firstOrFail();
    }

    protected string $orderStatus = 'created';

    protected function fakeGateway(): void
    {
        Http::fake([
            '*/v1/orders/ord-1' => fn () => Http::response(['id' => 'ord-1', 'status' => $this->orderStatus, 'total_amount' => '56.05', 'total_paid_amount' => '56.05', 'external_reference' => 'marcai-charge-'.SubscriptionCharge::query()->value('id')]),
            '*/v1/orders' => Http::response(['id' => 'ord-1', 'status' => 'created', 'transactions' => ['payments' => [['payment_method' => ['qr_code' => '00020126PIXDOMARCAI']]]]]),
            '*/preapproval/pre-1' => fn (Request $request) => $request->method() === 'PUT'
                ? Http::response(['id' => 'pre-1', 'status' => 'cancelled'])
                : Http::response(['id' => 'pre-1', 'status' => 'authorized', 'external_reference' => 'marcai-sub-1']),
            '*/preapproval' => Http::response(['id' => 'pre-1', 'init_point' => 'https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=pre-1']),
            '*/authorized_payments/*' => Http::response(['preapproval_id' => 'pre-1', 'status' => 'processed', 'transaction_amount' => 56.05, 'payment' => ['id' => 777, 'status' => 'approved']]),
            '*/checkout/preferences' => Http::response(['id' => 'pref-1', 'init_point' => 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=pref-1']),
            '*/v1/payments/*' => fn () => Http::response(['status' => 'approved', 'transaction_amount' => 590, 'external_reference' => 'marcai-charge-'.SubscriptionCharge::query()->value('id'), 'payment_type_id' => 'credit_card', 'date_approved' => '2026-10-05T10:00:00-03:00']),
        ]);
    }

    public function test_the_pix_before_the_due_date_has_the_early_discount_and_the_payment_activates_the_subscription(): void
    {
        $this->fakeGateway();
        $charge = $this->charge();
        $link = app(PlatformPaymentService::class)->linkFor($charge);

        $this->get($link)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Central/PlatformCharge')
            ->where('charge.amount_due', 56.05)
            ->where('charge.discount_percent', 5));

        $this->postJson($link.'/pix')->assertOk()->assertJsonPath('payment.pix.amount', 56.05);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/v1/orders') && $request['total_amount'] === '56.05' && $request['external_reference'] === 'marcai-charge-'.$charge->id);

        $this->orderStatus = 'processed';
        $this->postJson('/pagamentos/marcai?type=order&data.id=ord-1')->assertOk();

        $charge->refresh();
        $this->assertNotNull($charge->paid_at);
        $this->assertSame('pix', $charge->paid_via);
        $this->assertSame(SubscriptionStatus::Ativa, Subscription::find($charge->subscription_id)->status);
    }

    public function test_after_the_due_date_the_full_price_is_charged(): void
    {
        $charge = $this->charge();
        $this->travelTo(CarbonImmutable::parse('2026-10-11 09:00:00'));

        $this->assertSame(59.0, app(PlatformPaymentService::class)->amountDue($charge->refresh()));
    }

    public function test_the_annual_plan_opens_the_card_checkout_in_ten_installments(): void
    {
        $this->fakeGateway();
        $charge = $this->charge(BillingCycle::Anual);
        $link = app(PlatformPaymentService::class)->linkFor($charge);

        $this->post($link.'/cartao', [], ['X-Inertia' => 'true'])->assertStatus(409);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/checkout/preferences') && $request['payment_methods']['installments'] === 10);

        $this->postJson('/pagamentos/marcai?type=payment&data.id=123')->assertOk();
        $this->assertSame('cartao', $charge->refresh()->paid_via);
    }

    public function test_the_monthly_card_payment_has_no_installments(): void
    {
        $this->fakeGateway();
        $charge = $this->charge();

        $this->post(app(PlatformPaymentService::class)->linkFor($charge).'/cartao', [], ['X-Inertia' => 'true'])->assertStatus(409);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/checkout/preferences') && $request['payment_methods']['installments'] === 1);
    }

    public function test_auto_renewal_authorizes_the_card_pays_each_charge_and_stops_when_cancelled(): void
    {
        $this->fakeGateway();
        $charge = $this->charge();
        $subscription = Subscription::find($charge->subscription_id);
        $link = app(PlatformPaymentService::class)->linkFor($charge);

        $this->post($link.'/automatica', [], ['X-Inertia' => 'true'])->assertStatus(409);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/preapproval') && $request->method() === 'POST'
            && $request['auto_recurring']['frequency'] === 1 && $request['auto_recurring']['transaction_amount'] === 56.05
            && filled($request['payer_email']) && $request['auto_recurring']['start_date'] !== null);
        $this->assertSame('pending', $subscription->refresh()->auto_renew_status);

        $this->postJson('/pagamentos/marcai?type=subscription_preapproval&data.id=pre-1')->assertOk();
        $this->assertSame('authorized', $subscription->refresh()->auto_renew_status);

        $this->postJson('/pagamentos/marcai?type=subscription_authorized_payment&data.id=999')->assertOk();
        $this->assertSame('recorrente', $charge->refresh()->paid_via);
        $this->assertNotNull($charge->paid_at);

        app(BillingService::class)->update($subscription, ['status' => SubscriptionStatus::Cancelada->value]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/preapproval/pre-1') && $request->method() === 'PUT' && $request['status'] === 'cancelled');
        $this->assertNull($subscription->refresh()->auto_renew_id);
    }

    public function test_the_admin_charge_goes_with_the_payment_link_instead_of_the_fixed_pix(): void
    {
        $charge = $this->charge();
        $admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);

        $this->actingAs($admin)->post('http://localhost/admin/financeiro/clientes/'.$charge->tenant_id.'/cobranca')->assertSessionHasNoErrors();

        $announcement = Announcement::query()->latest('id')->firstOrFail();
        $this->assertStringContainsString('/mensalidade/', (string) $announcement->link_url);
        $this->assertNull($announcement->copy_text);
    }

    public function test_an_unknown_token_is_not_found_and_nothing_is_charged_without_the_gateway(): void
    {
        $this->get('http://localhost/mensalidade/'.str_repeat('a', 40))->assertNotFound();

        config(['payments.platform.access_token' => null]);
        $charge = $this->charge();

        $this->postJson(app(PlatformPaymentService::class)->linkFor($charge).'/pix')->assertStatus(422);
    }
}
