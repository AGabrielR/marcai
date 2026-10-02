<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\PartnerPayout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TelegramNotice;
use App\Models\User;
use App\Services\PayoutService;
use App\Services\PlatformDigestService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PartnerPayoutTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Partner $partner;

    protected User $seller;

    protected User $admin;

    protected Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->partner = Partner::create(['name' => 'Camila Ferraz', 'active' => true, 'pix_key' => 'camila@pix.com', 'pix_name' => 'Camila F']);
        $this->seller = User::factory()->create(['role' => UserRole::Vendedor, 'partner_id' => $this->partner->id, 'tenant_id' => null, 'active' => true]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
        $this->plan = Plan::create(['name' => 'Essencial', 'slug' => 'essencial', 'price' => 59, 'commission' => 20, 'active' => true]);
    }

    protected function client(string $slug, BillingCycle $cycle, string $startedOn, SubscriptionStatus $status = SubscriptionStatus::Ativa): Subscription
    {
        $tenant = $this->makeTenant(['slug' => $slug, 'name' => ucfirst($slug)]);

        return Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $this->plan->id,
            'partner_id' => $this->partner->id,
            'status' => $status,
            'cycle' => $cycle,
            'price' => $cycle->monthlyFromPlan(59),
            'commission' => 0,
            'started_on' => $startedOn,
        ]);
    }

    public function test_monthly_clients_pay_every_month_and_annual_clients_pay_the_whole_year_in_their_month(): void
    {
        $this->client('mensal', BillingCycle::Mensal, '2026-08-15');
        $this->client('anual', BillingCycle::Anual, '2026-09-03');
        $this->client('caloteiro', BillingCycle::Mensal, '2026-08-01', SubscriptionStatus::Inadimplente);
        $this->client('futuro', BillingCycle::Mensal, '2026-10-05');

        $service = app(PayoutService::class);

        $september = $service->generate(CarbonImmutable::parse('2026-09-01'))->first();
        $this->assertSame(11.8 + 118.0, (float) $september->amount);
        $this->assertCount(2, $september->details);

        $this->assertSame([], $service->generate(CarbonImmutable::parse('2026-10-01'))->all());

        $charges = app(\App\Services\SubscriptionChargeService::class);
        $admin = $this->admin;
        $charges->generate(CarbonImmutable::parse('2026-10-01'))
            ->filter(fn ($charge) => in_array($charge->tenant->slug, ['mensal', 'futuro'], true))
            ->each(fn ($charge) => $charges->markPaid($charge, $admin));

        $october = $service->generate(CarbonImmutable::parse('2026-10-01'))->first();
        $this->assertSame(round(59 * 0.2 * 2, 2), (float) $october->amount);
        $this->assertCount(2, $october->details);
    }

    public function test_a_paid_payout_is_frozen_and_only_the_admin_marks_it(): void
    {
        $this->client('mensal', BillingCycle::Mensal, '2026-08-15');
        $service = app(PayoutService::class);
        $payout = $service->generate(CarbonImmutable::parse('2026-09-01'))->first();

        $this->actingAs($this->seller)->post("http://localhost/admin/financeiro/repasses/{$payout->id}/pago")->assertForbidden();
        $this->actingAs($this->admin)->post("http://localhost/admin/financeiro/repasses/{$payout->id}/pago")->assertRedirect();
        $this->assertNotNull($payout->fresh()->paid_at);

        $this->client('outro', BillingCycle::Mensal, '2026-08-20');
        $service->generate(CarbonImmutable::parse('2026-09-01'));
        $this->assertSame(11.8, (float) $payout->fresh()->amount);
    }

    public function test_the_telegram_reminds_once_from_the_tenth_and_lists_who_has_no_pix(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-09 12:00:00'));
        TelegramNotice::query()->create(['key' => 'ligado']);
        $this->client('mensal', BillingCycle::Mensal, '2026-08-15');
        $digest = app(PlatformDigestService::class);

        $this->assertSame([], array_values(array_filter($digest->alerts(), fn ($line) => str_contains($line, 'vendedores'))));

        $this->travelTo(CarbonImmutable::parse('2026-10-10 08:00:00'));
        $this->partner->update(['pix_key' => null]);
        $alerts = array_values(array_filter($digest->alerts(), fn ($line) => str_contains($line, 'vendedores')));

        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('comissões de setembro de 2026', $alerts[0]);
        $this->assertStringContainsString('Camila Ferraz R$ 11,80 (sem chave Pix cadastrada)', $alerts[0]);
        $this->assertSame([], array_values(array_filter($digest->alerts(), fn ($line) => str_contains($line, 'vendedores'))));
    }

    public function test_the_seller_saves_the_pix_key_and_sees_the_payouts_but_never_the_admin_list(): void
    {
        $this->client('mensal', BillingCycle::Mensal, '2026-08-15');
        app(PayoutService::class)->generate(CarbonImmutable::parse('2026-09-01'));

        $this->actingAs($this->seller)->put('http://localhost/admin/minha-conta/pix', ['pix_key' => '67999990000', 'pix_name' => 'Camila'])->assertRedirect();
        $this->assertSame('67999990000', $this->partner->fresh()->pix_key);

        $this->actingAs($this->admin)->put('http://localhost/admin/minha-conta/pix', ['pix_key' => 'x'])->assertForbidden();

        $this->actingAs($this->seller)->get('http://localhost/admin/minhas-vendas')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('partner.has_pix', true)
                ->has('payouts', 1)
                ->where('payouts.0.amount', 11.8)
                ->where('payouts.0.partner.pix_key', null));

        $this->actingAs($this->seller)->get('http://localhost/admin/financeiro')->assertForbidden();
    }

    public function test_the_admin_attaches_the_pix_of_each_plan_and_charges_the_owner(): void
    {
        Storage::fake('public');
        $subscription = $this->client('cobrado', BillingCycle::Anual, '2026-09-03');
        $this->makeOwner($subscription->tenant, ['phone' => '(67) 99888-7766', 'name' => 'Rosa Lima']);

        $this->actingAs($this->admin)->post("http://localhost/admin/financeiro/planos/{$this->plan->id}/pix", [
            'pix_annual_code' => $this->pix(590),
            'annual_qr' => UploadedFile::fake()->image('qr.png'),
        ])->assertRedirect();

        $this->plan->refresh();
        Storage::disk('public')->assertExists($this->plan->pix_annual_qr);

        $this->actingAs($this->admin)->get('http://localhost/admin/financeiro')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('plans.0.pix.annual.code', $this->pix(590))
                ->where('plans.0.pix.annual.qr_url', '/storage/'.$this->plan->pix_annual_qr)
                ->where('plans.0.pix.monthly.code', null)
                ->where('tenants.0.owner.whatsapp', '5567998887766')
                ->where('tenants.0.subscription.cycle_value', BillingCycle::Anual->value)
                ->where('tenants.0.subscription.charge', 590)
                ->has('payouts'));

        $old = $this->plan->pix_annual_qr;
        $this->actingAs($this->admin)->post("http://localhost/admin/financeiro/planos/{$this->plan->id}/pix", [
            'pix_annual_code' => $this->pix(590),
            'remove_annual_qr' => true,
        ])->assertRedirect();

        Storage::disk('public')->assertMissing($old);
        $this->assertNull($this->plan->fresh()->pix_annual_qr);

        $this->actingAs($this->seller)->post("http://localhost/admin/financeiro/planos/{$this->plan->id}/pix", ['pix_annual_code' => 'x'])->assertForbidden();
    }

    protected function pix(float $amount): string
    {
        $field = fn (string $id, string $value) => $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
        $payload = $field('00', '01').$field('26', $field('00', 'br.gov.bcb.pix').$field('01', 'chave-teste'))
            .$field('52', '0000').$field('53', '986').$field('54', number_format($amount, 2, '.', ''))
            .$field('58', 'BR').$field('59', 'MARCAI').$field('60', 'COXIM').$field('62', $field('05', '***')).'6304';

        return $payload.\App\Support\PixCode::crc($payload);
    }

    public function test_a_pix_with_the_wrong_value_or_a_broken_code_is_refused(): void
    {
        $url = "http://localhost/admin/financeiro/planos/{$this->plan->id}/pix";

        $this->assertTrue(\App\Support\PixCode::valid($this->pix(59)));
        $this->assertSame(590.0, \App\Support\PixCode::amount($this->pix(590)));

        $this->actingAs($this->admin)->post($url, ['pix_monthly_code' => $this->pix(590), 'pix_annual_code' => $this->pix(590)])
            ->assertSessionHasErrors(['pix_monthly_code' => 'Este Pix cobra R$ 590,00, mas o plano mensal custa R$ 59,00. Confira se não colou o código de outro plano.'])
            ->assertSessionDoesntHaveErrors('pix_annual_code');

        $this->actingAs($this->admin)->post($url, ['pix_monthly_code' => substr($this->pix(59), 0, -6)])
            ->assertSessionHasErrors('pix_monthly_code');

        $this->actingAs($this->admin)->post($url, ['pix_monthly_code' => $this->pix(59), 'pix_annual_code' => $this->pix(590)])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get('http://localhost/admin/financeiro')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('plans.0.pix.monthly.amount', 59)
                ->where('plans.0.pix.annual.expected', 590));
    }

    public function test_the_charge_reaches_only_the_owners_of_that_business_as_a_comunicado_with_the_pix(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-10-05 09:00:00'));
        $subscription = $this->client('cobrado', BillingCycle::Anual, '2026-10-03');
        $owner = $this->makeOwner($subscription->tenant, ['phone' => '(67) 99888-7766']);
        User::factory()->staffOf($subscription->tenant)->create();
        $otherTenant = $this->makeTenant(['slug' => 'outro-negocio']);
        $otherOwner = $this->makeOwner($otherTenant, ['phone' => '(67) 99888-0000', 'email' => 'outro@exemplo.com']);
        app(\App\Support\TenantContext::class)->set(null);

        $this->actingAs($this->admin)->post("http://localhost/admin/financeiro/clientes/{$subscription->tenant_id}/cobranca")
            ->assertSessionHasErrors(['charge' => 'Cadastre antes o Pix anual do plano Essencial (Planos → Pix de cobrança).']);

        $this->actingAs($this->admin)->post("http://localhost/admin/financeiro/planos/{$this->plan->id}/pix", [
            'pix_annual_code' => $this->pix(590),
            'annual_qr' => UploadedFile::fake()->image('qr.png'),
        ])->assertRedirect();

        $this->actingAs($this->seller)->post("http://localhost/admin/financeiro/clientes/{$subscription->tenant_id}/cobranca")->assertForbidden();
        $this->actingAs($this->admin)->post("http://localhost/admin/financeiro/clientes/{$subscription->tenant_id}/cobranca")->assertRedirect()->assertSessionHasNoErrors();

        $announcement = \App\Models\Announcement::latest('id')->firstOrFail();
        $this->assertSame([$owner->id], $announcement->recipients()->pluck('user_id')->all());
        $this->assertSame($this->pix(590), $announcement->copy_text);
        $this->assertTrue($announcement->highlight);
        $this->assertStringContainsString('Valor: R$ 590,00', $announcement->body);
        $this->assertStringContainsString('Vencimento: 10/10/2026', $announcement->body);
        $this->assertSame('Anuidade 2026/2027 do Marcaí', $announcement->title);
        $this->assertNotNull($subscription->charges()->first()->charged_at);
        $this->assertCount(1, $announcement->attachments);
        Storage::disk('local')->assertExists($announcement->attachments->first()->path);

        $this->actingAs($owner)->get($this->tenantUrl($subscription->tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.highlight', $announcement->id)
                ->where('inbox.items.0.copy_text', $this->pix(590))
                ->where('inbox.items.0.copy_label', 'Copiar código Pix'));
        app(\App\Support\TenantContext::class)->set(null);

        $this->actingAs($otherOwner)->get($this->tenantUrl($otherTenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('inbox.unread', 0));
    }
}
