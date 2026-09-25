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
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class SellerAccessTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function plan(): Plan
    {
        return Plan::firstOrCreate(
            ['slug' => 'essencial'],
            ['name' => 'Essencial', 'price' => 89, 'commission' => 20, 'active' => true]
        );
    }

    protected function seller(string $name): array
    {
        $partner = Partner::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'active' => true]);

        $user = User::factory()->create([
            'role' => UserRole::Vendedor,
            'partner_id' => $partner->id,
            'active' => true,
        ]);

        return [$user, $partner];
    }

    protected function sellTo(Partner $partner, string $slug): Tenant
    {
        $tenant = $this->makeTenant(['slug' => $slug, 'name' => ucfirst($slug)]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $this->plan()->id,
            'partner_id' => $partner->id,
            'price' => 89,
            'commission' => 20,
            'status' => SubscriptionStatus::Ativa,
            'started_on' => now()->toDateString(),
        ]);

        return $tenant->refresh();
    }

    public function test_seller_cannot_open_the_financial_screen(): void
    {
        [$user] = $this->seller('Maria');

        $this->actingAs($user)->get('http://localhost/admin/financeiro')->assertForbidden();
    }

    public function test_seller_cannot_open_the_platform_report_or_dashboard(): void
    {
        [$user] = $this->seller('Maria');

        $this->actingAs($user)->get('http://localhost/admin/relatorios')->assertForbidden();
        $this->actingAs($user)->get('http://localhost/admin/dashboard')->assertForbidden();
    }

    public function test_seller_only_sees_its_own_clients(): void
    {
        [$maria, $mariaPartner] = $this->seller('Maria');
        [, $joaoPartner] = $this->seller('Joao');

        $this->sellTo($mariaPartner, 'cliente-da-maria');
        $this->sellTo($joaoPartner, 'cliente-do-joao');

        $this->actingAs($maria)
            ->get('http://localhost/admin/tenants')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('tenants', 1)
                ->where('tenants.0.slug', 'cliente-da-maria')
                ->where('isSeller', true)
                ->where('metrics', null));
    }

    public function test_seller_cannot_edit_a_client_from_another_seller(): void
    {
        [$maria, ] = $this->seller('Maria');
        [, $joaoPartner] = $this->seller('Joao');

        $alheio = $this->sellTo($joaoPartner, 'cliente-do-joao');

        $this->actingAs($maria)
            ->get("http://localhost/admin/tenants/{$alheio->id}/edit")
            ->assertForbidden();

        $this->actingAs($maria)
            ->patch("http://localhost/admin/tenants/{$alheio->id}/toggle")
            ->assertForbidden();

        $this->actingAs($maria)
            ->delete("http://localhost/admin/tenants/{$alheio->id}")
            ->assertForbidden();
    }

    public function test_a_sale_by_the_seller_is_registered_in_their_own_name(): void
    {
        [$maria, $mariaPartner] = $this->seller('Maria');
        [, $joaoPartner] = $this->seller('Joao');

        $this->actingAs($maria)
            ->post('http://localhost/admin/tenants', [
                'name' => 'Novo Cliente',
                'slug' => 'novo-cliente',
                'mode' => 1,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 30,
                'max_advance_days' => 60,
                'reminder_minutes_before' => 20,
                'active' => true,
                'plan_id' => $this->plan()->id,
                'partner_id' => $joaoPartner->id,
                'subscription_status' => SubscriptionStatus::Ativa->value,
                'owner_name' => 'Dono',
                'owner_email' => 'dono@exemplo.com.br',
                'owner_password' => 'senha-forte-123',
            ])
            ->assertRedirect();

        $subscription = Tenant::where('slug', 'novo-cliente')->firstOrFail()->subscription;

        $this->assertSame($mariaPartner->id, $subscription->partner_id);
        $this->assertNotSame($joaoPartner->id, $subscription->partner_id);
    }

    public function test_the_seller_screen_shows_the_tier_and_the_commission(): void
    {
        [$maria, $partner] = $this->seller('Maria');

        foreach (range(1, 6) as $i) {
            $this->sellTo($partner, 'cli-'.$i);
        }

        $this->actingAs($maria)
            ->get('http://localhost/admin/minhas-vendas')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('progress.clients', 6)
                ->where('progress.tier.percent', 25)
                ->where('totals.commission', 133.5)
                ->has('clients', 6));
    }

    public function test_a_seller_without_partner_is_blocked(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Vendedor,
            'partner_id' => null,
            'active' => true,
        ]);

        $this->actingAs($user)->get('http://localhost/admin/tenants')->assertForbidden();
    }

    public function test_admin_keeps_full_access(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'active' => true]);
        [, $partner] = $this->seller('Maria');
        $this->sellTo($partner, 'cliente-da-maria');

        $this->actingAs($admin)->get('http://localhost/admin/financeiro')->assertOk();
        $this->actingAs($admin)
            ->get('http://localhost/admin/tenants')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('isSeller', false));
    }

    public function test_seller_logs_in_on_the_central_domain_and_lands_on_sales(): void
    {
        [$user] = $this->seller('Maria');
        $user->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('senha-de-teste')])->save();

        $this->post('http://localhost/login', [
            'email' => $user->email,
            'password' => 'senha-de-teste',
        ])->assertRedirect(route('admin.sales'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_seller_without_partner_cannot_log_in_centrally(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Vendedor,
            'partner_id' => null,
            'active' => true,
            'password' => \Illuminate\Support\Facades\Hash::make('senha-de-teste'),
        ]);

        $this->post('http://localhost/login', [
            'email' => $user->email,
            'password' => 'senha-de-teste',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
