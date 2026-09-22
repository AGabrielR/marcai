<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Location;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PlanLimitTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function planFor(Tenant $tenant, ?int $professionals, ?int $locations): Plan
    {
        $plan = Plan::create([
            'name' => 'Teste',
            'slug' => 'teste-'.$tenant->id,
            'price' => 149,
            'commission' => 30,
            'max_professionals' => $professionals,
            'max_locations' => $locations,
            'active' => true,
        ]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'price' => 149,
            'commission' => 30,
            'status' => SubscriptionStatus::Ativa,
            'started_on' => now()->toDateString(),
        ]);

        return $plan;
    }

    public function test_professional_limit_blocks_the_next_one(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $this->planFor($tenant, 2, 2);
        Professional::factory()->count(2)->create(['tenant_id' => $tenant->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->from($this->tenantUrl($tenant, '/painel/profissionais/novo'))
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Terceiro barbeiro',
                'color' => '#0D9488',
                'active' => true,
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(2, Professional::withoutGlobalScope('tenant')->count());
    }

    public function test_professional_within_the_limit_is_created(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $this->planFor($tenant, 3, 2);
        Professional::factory()->count(2)->create(['tenant_id' => $tenant->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Terceiro barbeiro',
                'color' => '#0D9488',
                'active' => true,
            ])
            ->assertRedirect(route('panel.professionals.index'));

        $this->assertSame(3, Professional::withoutGlobalScope('tenant')->count());
    }

    public function test_location_limit_blocks_the_next_one(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true]);
        $this->planFor($tenant, 5, 1);
        Location::factory()->create(['tenant_id' => $tenant->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->from($this->tenantUrl($tenant, '/painel/locais/novo'))
            ->post($this->tenantUrl($tenant, '/painel/locais'), [
                'name' => 'Segunda unidade',
                'active' => true,
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Location::withoutGlobalScope('tenant')->count());
    }

    public function test_plan_without_limit_never_blocks(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $this->planFor($tenant, null, null);
        Professional::factory()->count(8)->create(['tenant_id' => $tenant->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Mais um',
                'color' => '#0D9488',
                'active' => true,
            ])
            ->assertRedirect();

        $this->assertSame(9, Professional::withoutGlobalScope('tenant')->count());
    }

    public function test_tenant_without_plan_is_not_blocked(): void
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        Professional::factory()->count(4)->create(['tenant_id' => $tenant->id]);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Sem plano',
                'color' => '#0D9488',
                'active' => true,
            ])
            ->assertRedirect();

        $this->assertSame(5, Professional::withoutGlobalScope('tenant')->count());
    }

    public function test_admin_assigns_the_plan_on_the_tenant_screen(): void
    {
        $plan = Plan::create([
            'name' => 'Profissional', 'slug' => 'profissional', 'price' => 149, 'commission' => 30,
            'max_professionals' => 5, 'max_locations' => 2, 'active' => true,
        ]);
        $partner = Partner::create(['name' => 'Camila', 'active' => true]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('http://localhost/admin/tenants', [
                'name' => 'Nova Barbearia',
                'slug' => 'nova-barbearia',
                'mode' => 1,
                'active' => true,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 60,
                'max_advance_days' => 30,
                'owner_name' => 'Dono',
                'owner_email' => 'dono@exemplo.com',
                'owner_password' => 'senha12345',
                'plan_id' => $plan->id,
                'partner_id' => $partner->id,
                'subscription_status' => SubscriptionStatus::Ativa->value,
                'subscription_price' => 149,
                'subscription_commission' => 30,
                'started_on' => now()->toDateString(),
            ])
            ->assertRedirect();

        $tenant = Tenant::where('slug', 'nova-barbearia')->firstOrFail();
        $subscription = $tenant->subscription;

        $this->assertNotNull($subscription);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame($partner->id, $subscription->partner_id);
        $this->assertSame('149.00', $subscription->price);
    }

    public function test_direct_sale_can_discount_down_to_the_commission(): void
    {
        $plan = Plan::create([
            'name' => 'Profissional', 'slug' => 'profissional', 'price' => 149, 'commission' => 30,
            'max_professionals' => 5, 'max_locations' => 2, 'active' => true,
        ]);
        $tenant = $this->makeTenant();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put("http://localhost/admin/tenants/{$tenant->id}", [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'mode' => 1,
                'active' => true,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 60,
                'max_advance_days' => 30,
                'plan_id' => $plan->id,
                'partner_id' => null,
                'subscription_status' => SubscriptionStatus::Ativa->value,
                'subscription_price' => 119,
                'subscription_commission' => 0,
                'started_on' => now()->toDateString(),
            ])
            ->assertRedirect();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('119.00', $subscription->price);
        $this->assertSame('0.00', $subscription->commission);
        $this->assertNull($subscription->partner_id);
    }

    public function test_tenant_edit_screen_shows_plan_and_quota(): void
    {
        $tenant = $this->makeTenant();
        $this->planFor($tenant, 5, 2);
        Professional::factory()->count(2)->create(['tenant_id' => $tenant->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get("http://localhost/admin/tenants/{$tenant->id}/edit")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Tenants/Edit')
                ->has('billing.plans')
                ->where('quota.professionals.used', 2)
                ->where('quota.professionals.limit', 5)
                ->where('quota.professionals.remaining', 3));
    }
}
