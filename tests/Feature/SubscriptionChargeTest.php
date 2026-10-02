<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\TelegramNotice;
use App\Models\User;
use App\Services\BillingService;
use App\Services\PayoutService;
use App\Services\PlatformDigestService;
use App\Services\SubscriptionChargeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class SubscriptionChargeTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Plan $plan;

    protected Partner $partner;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00'));
        $this->plan = Plan::create(['name' => 'Essencial', 'slug' => 'essencial', 'price' => 59, 'commission' => 20, 'active' => true]);
        $this->partner = Partner::create(['name' => 'Camila Ferraz', 'active' => true]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function subscribe(string $slug, SubscriptionStatus $status, string $startedOn, BillingCycle $cycle = BillingCycle::Mensal, ?int $partnerId = null): Subscription
    {
        $tenant = $this->makeTenant(['slug' => $slug, 'name' => ucfirst($slug)]);

        return app(BillingService::class)->create([
            'tenant_id' => $tenant->id,
            'plan_id' => $this->plan->id,
            'partner_id' => $partnerId,
            'status' => $status->value,
            'cycle' => $cycle->value,
            'started_on' => $startedOn,
        ]);
    }

    protected function charges(string $month): \Illuminate\Support\Collection
    {
        return app(SubscriptionChargeService::class)->generate(CarbonImmutable::parse($month))->keyBy(fn ($charge) => $charge->tenant->slug);
    }

    public function test_the_first_month_is_free_and_every_charge_is_due_on_the_tenth(): void
    {
        $trial = $this->subscribe('gratis', SubscriptionStatus::Teste, '2026-10-01');
        $this->subscribe('tarde', SubscriptionStatus::Ativa, '2026-10-20');
        $this->subscribe('anual', SubscriptionStatus::Ativa, '2026-10-03', BillingCycle::Anual);
        $this->subscribe('antigo', SubscriptionStatus::Ativa, '2026-08-15');
        $this->subscribe('cancelado', SubscriptionStatus::Cancelada, '2026-08-15');

        $this->assertSame('2026-11-01', $trial->trial_ends_on->toDateString());

        $october = $this->charges('2026-10-01');
        $this->assertEqualsCanonicalizing(['tarde', 'anual', 'antigo'], $october->keys()->all());
        $this->assertSame('2026-10-20', $october['tarde']->due_on->toDateString());
        $this->assertSame('2026-10-10', $october['antigo']->due_on->toDateString());
        $this->assertSame(590.0, (float) $october['anual']->amount);

        $november = $this->charges('2026-11-01');
        $this->assertEqualsCanonicalizing(['gratis', 'tarde', 'antigo'], $november->keys()->all());
        $this->assertSame('2026-11-10', $november['gratis']->due_on->toDateString());
        $this->assertSame(59.0, (float) $november['gratis']->amount);

        $this->assertTrue($this->charges('2027-10-01')->has('anual'));
        $this->assertSame([], app(SubscriptionChargeService::class)->generate(CarbonImmutable::parse('2026-09-01'))->all());

        $before = SubscriptionCharge::count();
        $this->charges('2026-11-01');
        $this->assertSame($before, SubscriptionCharge::count());
    }

    public function test_paying_activates_the_client_and_only_paid_months_pay_commission(): void
    {
        $paid = $this->subscribe('pagou', SubscriptionStatus::Teste, '2026-10-01', partnerId: $this->partner->id);
        $this->subscribe('nao-pagou', SubscriptionStatus::Teste, '2026-10-01', partnerId: $this->partner->id);
        $service = app(SubscriptionChargeService::class);

        $november = $this->charges('2026-11-01');
        $service->markPaid($november['pagou'], $this->admin);

        $this->assertSame(SubscriptionStatus::Ativa, $paid->fresh()->status);
        $this->assertSame([], app(PayoutService::class)->generate(CarbonImmutable::parse('2026-10-01'))->all());

        $payout = app(PayoutService::class)->generate(CarbonImmutable::parse('2026-11-01'))->first();
        $this->assertSame(11.8, (float) $payout->amount);
        $this->assertSame('Pagou', $payout->details[0]['tenant']);

        $this->charges('2026-11-01');
        $this->assertNotNull($november['pagou']->fresh()->paid_at);

        $service->markUnpaid($november['pagou']->fresh());
        $this->assertSame([], app(PayoutService::class)->generate(CarbonImmutable::parse('2026-11-01'))->all());
    }

    public function test_the_telegram_warns_at_the_start_of_the_month_and_on_the_due_day_once(): void
    {
        TelegramNotice::query()->create(['key' => 'ligado']);
        $this->subscribe('devendo', SubscriptionStatus::Ativa, '2026-08-15');
        $this->subscribe('em-dia', SubscriptionStatus::Ativa, '2026-08-15');
        $cancelled = $this->subscribe('saiu', SubscriptionStatus::Ativa, '2026-08-15');
        $digest = app(PlatformDigestService::class);
        $about = fn (array $alerts, string $text) => array_values(array_filter($alerts, fn ($line) => str_contains($line, $text)));

        $this->travelTo(CarbonImmutable::parse('2026-11-01 08:30:00'));
        $opening = $about($digest->alerts(), 'Mensalidades de novembro de 2026');
        $this->assertCount(1, $opening);
        $this->assertStringContainsString('Devendo R$ 59,00', $opening[0]);

        app(SubscriptionChargeService::class)->markPaid(SubscriptionCharge::whereHas('tenant', fn ($q) => $q->where('slug', 'em-dia'))->where('period', '2026-11')->firstOrFail(), $this->admin);
        $cancelled->update(['status' => SubscriptionStatus::Cancelada]);

        $this->travelTo(CarbonImmutable::parse('2026-11-10 07:00:00'));
        $this->assertSame([], $about($digest->alerts(), 'sem pagamento'));

        $this->travelTo(CarbonImmutable::parse('2026-11-10 08:05:00'));
        $due = $about($digest->alerts(), 'sem pagamento');
        $this->assertCount(1, $due);
        $this->assertStringContainsString('Devendo, mensalidade de novembro de 2026, R$ 59,00, venc. 10/11/2026', $due[0]);
        $this->assertStringNotContainsString('Em-dia', $due[0]);
        $this->assertStringNotContainsString('Saiu', $due[0]);

        $this->assertSame([], $about($digest->alerts(), 'sem pagamento'));
    }

    public function test_the_billing_screen_shows_the_charge_and_only_the_admin_marks_it(): void
    {
        $subscription = $this->subscribe('cliente', SubscriptionStatus::Ativa, '2026-08-15');
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'partner_id' => $this->partner->id, 'tenant_id' => null, 'active' => true]);

        $this->travelTo(CarbonImmutable::parse('2026-10-11 10:00:00'));
        $this->actingAs($this->admin)->get('http://localhost/admin/financeiro')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tenants.0.subscription.billing.charge.label', 'Mensalidade de outubro de 2026')
                ->where('tenants.0.subscription.billing.charge.overdue', true)
                ->where('tenants.0.subscription.billing.charge.due_on', '10/10/2026'));

        $charge = $subscription->charges()->firstOrFail();
        $this->actingAs($seller)->post("http://localhost/admin/financeiro/mensalidades/{$charge->id}/pago")->assertForbidden();
        $this->actingAs($this->admin)->post("http://localhost/admin/financeiro/mensalidades/{$charge->id}/pago")->assertRedirect();
        $this->assertNotNull($charge->fresh()->paid_at);

        $this->actingAs($this->admin)->delete("http://localhost/admin/financeiro/mensalidades/{$charge->id}/pago")->assertRedirect();
        $this->assertNull($charge->fresh()->paid_at);
    }

    public function test_a_new_client_on_the_free_month_gets_the_date_from_the_form(): void
    {
        $this->actingAs($this->admin)->post('http://localhost/admin/tenants', [
            'name' => 'Salao Gratis',
            'slug' => 'salao-gratis',
            'mode' => 1,
            'primary_color' => '#0D9488',
            'secondary_color' => '#18181B',
            'timezone' => 'America/Sao_Paulo',
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 30,
            'max_advance_days' => 60,
            'reminder_minutes_before' => 20,
            'active' => true,
            'owner_name' => 'Dona do Salao',
            'owner_email' => 'dona@salaogratis.com.br',
            'owner_password' => 'senha-bem-forte',
            'plan_id' => $this->plan->id,
            'subscription_status' => SubscriptionStatus::Teste->value,
            'subscription_cycle' => BillingCycle::Mensal->value,
            'started_on' => '2026-10-01',
            'subscription_trial_ends_on' => '2026-11-15',
        ])->assertSessionHasNoErrors();

        $subscription = Subscription::firstOrFail();
        $this->assertSame('2026-11-15', $subscription->trial_ends_on->toDateString());
        $this->assertFalse($this->charges('2026-11-01')->has('salao-gratis'));
        $this->assertSame('2026-12-10', $this->charges('2026-12-01')['salao-gratis']->due_on->toDateString());
    }
}
