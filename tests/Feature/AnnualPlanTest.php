<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionChangeRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AnnualPlanTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function plan(string $name = 'Essencial', float $price = 59): Plan
    {
        return Plan::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'price' => $price, 'commission' => 20, 'active' => true, 'max_professionals' => 1, 'max_locations' => 1]);
    }

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Salao Anual',
            'slug' => 'salao-anual',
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
            'owner_email' => 'dona@salaoanual.com.br',
            'owner_password' => 'senha-bem-forte',
        ], $overrides);
    }

    public function test_the_annual_plan_pays_ten_months_and_uses_twelve(): void
    {
        $this->assertSame(49.17, BillingCycle::Anual->monthlyFromPlan(59));
        $this->assertSame(590.0, BillingCycle::Anual->charge(49.17));
        $this->assertSame(1490.0, BillingCycle::Anual->charge(BillingCycle::Anual->monthlyFromPlan(149)));
        $this->assertSame(2490.0, BillingCycle::Anual->charge(BillingCycle::Anual->monthlyFromPlan(249)));
        $this->assertSame(59.0, BillingCycle::Mensal->monthlyFromPlan(59));
        $this->assertSame(59.0, BillingCycle::Mensal->charge(59));
    }

    public function test_the_landing_shows_the_plans_with_the_annual_price(): void
    {
        $this->plan('Essencial', 59);
        $this->plan('Profissional', 149);
        Plan::create(['name' => 'Antigo', 'slug' => 'antigo', 'price' => 10, 'commission' => 0, 'active' => false]);

        $this->get('http://localhost/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Central/Welcome')
                ->has('plans', 2)
                ->where('plans.0.name', 'Essencial')
                ->where('plans.0.price', 59)
                ->where('plans.0.annual_monthly', 49.17)
                ->where('plans.0.annual_total', 590)
                ->where('plans.1.annual_total', 1490));
    }

    public function test_a_client_sold_on_the_annual_plan_keeps_the_monthly_equivalent_for_revenue_and_commission(): void
    {
        $plan = $this->plan();
        $partner = Partner::create(['name' => 'Parceria Sul', 'active' => true]);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'partner_id' => $partner->id, 'tenant_id' => null, 'active' => true]);

        $this->actingAs($seller)->post('http://localhost/admin/tenants', $this->payload([
            'plan_id' => $plan->id,
            'subscription_status' => SubscriptionStatus::Ativa->value,
            'subscription_cycle' => BillingCycle::Anual->value,
        ]))->assertRedirect();

        $subscription = Tenant::where('slug', 'salao-anual')->firstOrFail()->subscription;

        $this->assertSame(BillingCycle::Anual, $subscription->cycle);
        $this->assertSame(49.17, (float) $subscription->price);
        $this->assertSame(590.0, $subscription->chargeAmount());
        $this->assertSame($partner->id, $subscription->partner_id);
        $this->assertSame(49.17, app(BillingService::class)->summary()['mrr']);
    }

    public function test_changing_a_sellers_client_to_annual_waits_for_approval(): void
    {
        $plan = $this->plan();
        $partner = Partner::create(['name' => 'Parceria Sul', 'active' => true]);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'partner_id' => $partner->id, 'tenant_id' => null, 'active' => true]);
        $tenant = $this->makeTenant(['slug' => 'cliente-mensal']);
        $this->makeOwner($tenant);
        $subscription = Subscription::create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'partner_id' => $partner->id, 'status' => SubscriptionStatus::Ativa, 'price' => 59, 'commission' => 20, 'started_on' => now()->toDateString()]);

        $this->actingAs($seller)->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload([
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'owner_email' => null,
            'owner_password' => null,
            'plan_id' => $plan->id,
            'subscription_status' => SubscriptionStatus::Ativa->value,
            'subscription_price' => 49.17,
            'subscription_cycle' => BillingCycle::Anual->value,
        ]))->assertRedirect();

        $this->assertSame(BillingCycle::Mensal, $subscription->fresh()->cycle);
        $request = SubscriptionChangeRequest::firstOrFail();
        $this->assertSame(['from' => 1, 'to' => 2], $request->changes['subscription_cycle']);

        $admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
        app(\App\Services\SubscriptionChangeService::class)->approve($request, $admin);

        $this->assertSame(BillingCycle::Anual, $subscription->fresh()->cycle);
        $this->assertSame(49.17, (float) $subscription->fresh()->price);
    }
}
