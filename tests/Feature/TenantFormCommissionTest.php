<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class TenantFormCommissionTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function plan(): Plan
    {
        return Plan::firstOrCreate(
            ['slug' => 'profissional'],
            ['name' => 'Profissional', 'price' => 149, 'commission' => 30, 'active' => true]
        );
    }

    protected function seller(string $name): array
    {
        $partner = Partner::create(['name' => $name, 'slug' => Str::slug($name), 'active' => true]);

        $user = User::factory()->create([
            'role' => UserRole::Vendedor,
            'partner_id' => $partner->id,
            'active' => true,
        ]);

        return [$user, $partner];
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function sell(Partner $partner, int $howMany, SubscriptionStatus $status = SubscriptionStatus::Ativa): Tenant
    {
        $tenant = null;

        for ($i = 0; $i < $howMany; $i++) {
            $tenant = $this->makeTenant(['slug' => 'cli-'.$partner->id.'-'.$status->value.'-'.$i, 'name' => 'Cliente '.$i]);

            Subscription::create([
                'tenant_id' => $tenant->id,
                'plan_id' => $this->plan()->id,
                'partner_id' => $partner->id,
                'price' => 149,
                'commission' => 30,
                'status' => $status,
                'started_on' => now()->toDateString(),
            ]);
        }

        return $tenant->refresh();
    }

    public function test_the_seller_form_only_carries_the_sellers_own_partner_and_tier(): void
    {
        [$maria] = $this->seller('Maria');
        [, $joao] = $this->seller('Joao');
        $this->sell($joao, 7);
        $mariaPartner = $maria->partner_id;
        $this->sell(Partner::find($mariaPartner), 5);

        $this->actingAs($maria)
            ->get('http://localhost/admin/tenants/create')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Tenants/Create')
                ->where('billing.seller_partner_id', $mariaPartner)
                ->has('billing.partners', 1)
                ->where('billing.partners.0.id', $mariaPartner)
                ->where('billing.partners.0.commission.clients', 5)
                ->where('billing.partners.0.commission.percent', 20)
                ->where('billing.partners.0.commission.next_percent', 25)
                ->where('billing.partners.0.commission.next_tier', 'Bronze')
            );
    }

    public function test_the_admin_form_lists_every_partner_with_its_tier(): void
    {
        [, $maria] = $this->seller('Maria');
        [, $joao] = $this->seller('Joao');
        $this->sell($joao, 6);

        $this->actingAs($this->admin())
            ->get('http://localhost/admin/tenants/create')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('billing.seller_partner_id', null)
                ->has('billing.partners', 2)
                ->where('billing.partners.0.name', 'Joao')
                ->where('billing.partners.0.commission.percent', 25)
                ->where('billing.partners.1.name', 'Maria')
                ->where('billing.partners.1.commission.clients', 0)
                ->where('billing.partners.1.commission.percent', 0)
                ->where('billing.partners.1.commission.next_percent', 20)
            );
    }

    public function test_the_edit_form_says_whether_the_client_already_counts_for_the_portfolio(): void
    {
        [$maria, $partner] = $this->seller('Maria');
        $active = $this->sell($partner, 1);
        $trial = $this->sell($partner, 1, SubscriptionStatus::Teste);

        $this->actingAs($maria)
            ->get("http://localhost/admin/tenants/{$active->id}/edit")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.counted_partner_id', $partner->id));

        $this->actingAs($maria)
            ->get("http://localhost/admin/tenants/{$trial->id}/edit")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.counted_partner_id', null));
    }

    public function test_the_statuses_say_which_ones_generate_commission(): void
    {
        $this->actingAs($this->admin())
            ->get('http://localhost/admin/tenants/create')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('billing.statuses.0.billable', false)
                ->where('billing.statuses.1.billable', true)
                ->where('billing.statuses.2.billable', true)
                ->where('billing.statuses.3.billable', false)
            );
    }

    public function test_the_financial_screen_shows_the_tier_commission_not_the_frozen_column(): void
    {
        [, $partner] = $this->seller('Maria');
        $tenant = $this->sell($partner, 6);
        $trial = $this->sell($partner, 1, SubscriptionStatus::Teste);

        $this->actingAs($this->admin())
            ->get('http://localhost/admin/financeiro')
            ->assertInertia(function (AssertableInertia $page) use ($tenant, $trial) {
                $rows = collect($page->toArray()['props']['tenants'])->keyBy('id');

                $this->assertEquals(37.25, $rows[$tenant->id]['subscription']['commission']);
                $this->assertEquals(111.75, $rows[$tenant->id]['subscription']['net']);
                $this->assertEquals(0, $rows[$trial->id]['subscription']['commission']);
            });
    }
}
