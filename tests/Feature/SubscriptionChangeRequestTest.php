<?php

namespace Tests\Feature;

use App\Enums\ChangeRequestStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionChangeRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class SubscriptionChangeRequestTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Plan $basic;

    protected Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basic = Plan::create(['name' => 'Essencial', 'slug' => 'essencial', 'price' => 89, 'commission' => 20, 'active' => true]);
        $this->pro = Plan::create(['name' => 'Profissional', 'slug' => 'profissional', 'price' => 149, 'commission' => 30, 'active' => true]);
    }

    protected function seller(): array
    {
        $partner = Partner::create(['name' => 'Maria', 'active' => true]);
        $user = User::factory()->create(['role' => UserRole::Vendedor, 'partner_id' => $partner->id, 'active' => true]);

        return [$user, $partner];
    }

    protected function sold(Partner $partner): Tenant
    {
        $tenant = $this->makeTenant(['slug' => 'cliente', 'name' => 'Cliente']);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $this->basic->id,
            'partner_id' => $partner->id,
            'price' => 89,
            'commission' => 20,
            'status' => SubscriptionStatus::Teste,
            'started_on' => now()->toDateString(),
        ]);

        return $tenant->refresh();
    }

    protected function payload(Tenant $tenant, array $extra = []): array
    {
        return array_merge([
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'mode' => 1,
            'primary_color' => '#0D9488',
            'secondary_color' => '#18181B',
            'timezone' => 'America/Sao_Paulo',
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 30,
            'max_advance_days' => 60,
            'reminder_minutes_before' => 20,
            'active' => true,
        ], $extra);
    }

    public function test_the_seller_choice_applies_right_away_on_creation(): void
    {
        [$seller, $partner] = $this->seller();

        $this->actingAs($seller)
            ->post('http://localhost/admin/tenants', $this->payload(new Tenant(['name' => 'Novo', 'slug' => 'novo']), [
                'plan_id' => $this->pro->id,
                'subscription_status' => SubscriptionStatus::Ativa->value,
                'owner_name' => 'Dono',
                'owner_email' => 'dono@exemplo.com.br',
                'owner_password' => 'senha-forte-123',
            ]))
            ->assertRedirect();

        $subscription = Tenant::where('slug', 'novo')->firstOrFail()->subscription;

        $this->assertSame($this->pro->id, $subscription->plan_id);
        $this->assertSame(SubscriptionStatus::Ativa, $subscription->status);
        $this->assertSame(0, SubscriptionChangeRequest::count());
    }

    public function test_a_seller_change_becomes_a_pending_request(): void
    {
        [$seller, $partner] = $this->seller();
        $tenant = $this->sold($partner);

        $this->actingAs($seller)
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload($tenant, [
                'plan_id' => $this->pro->id,
                'subscription_status' => SubscriptionStatus::Ativa->value,
            ]))
            ->assertRedirect();

        $subscription = $tenant->refresh()->subscription;

        $this->assertSame($this->basic->id, $subscription->plan_id);
        $this->assertSame(SubscriptionStatus::Teste, $subscription->status);

        $request = SubscriptionChangeRequest::firstOrFail();

        $this->assertSame(ChangeRequestStatus::Pendente, $request->status);
        $this->assertSame($this->pro->id, $request->changes['plan_id']['to']);
        $this->assertSame($seller->id, $request->requested_by_id);
    }

    public function test_approving_applies_the_change(): void
    {
        [$seller, $partner] = $this->seller();
        $tenant = $this->sold($partner);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'active' => true]);

        $this->actingAs($seller)
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload($tenant, [
                'plan_id' => $this->pro->id,
                'subscription_status' => SubscriptionStatus::Ativa->value,
            ]));

        $request = SubscriptionChangeRequest::firstOrFail();

        $this->actingAs($admin)
            ->post("http://localhost/admin/financeiro/alteracoes/{$request->id}/aprovar")
            ->assertRedirect();

        $subscription = $tenant->refresh()->subscription;

        $this->assertSame($this->pro->id, $subscription->plan_id);
        $this->assertSame(SubscriptionStatus::Ativa, $subscription->status);
        $this->assertSame(ChangeRequestStatus::Aprovada, $request->refresh()->status);
    }

    public function test_rejecting_leaves_everything_as_it_was(): void
    {
        [$seller, $partner] = $this->seller();
        $tenant = $this->sold($partner);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'active' => true]);

        $this->actingAs($seller)
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload($tenant, [
                'plan_id' => $this->pro->id,
                'subscription_status' => SubscriptionStatus::Ativa->value,
            ]));

        $request = SubscriptionChangeRequest::firstOrFail();

        $this->actingAs($admin)
            ->post("http://localhost/admin/financeiro/alteracoes/{$request->id}/recusar", ['note' => 'Sem desconto agora'])
            ->assertRedirect();

        $this->assertSame($this->basic->id, $tenant->refresh()->subscription->plan_id);
        $this->assertSame(ChangeRequestStatus::Recusada, $request->refresh()->status);
        $this->assertSame('Sem desconto agora', $request->note);
    }

    public function test_the_admin_changes_directly_without_a_request(): void
    {
        [, $partner] = $this->seller();
        $tenant = $this->sold($partner);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'active' => true]);

        $this->actingAs($admin)
            ->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload($tenant, [
                'plan_id' => $this->pro->id,
                'partner_id' => $partner->id,
                'subscription_status' => SubscriptionStatus::Ativa->value,
            ]))
            ->assertRedirect();

        $this->assertSame($this->pro->id, $tenant->refresh()->subscription->plan_id);
        $this->assertSame(0, SubscriptionChangeRequest::count());
    }

    public function test_a_second_request_replaces_the_first(): void
    {
        [$seller, $partner] = $this->seller();
        $tenant = $this->sold($partner);

        foreach ([$this->pro->id, $this->basic->id] as $planId) {
            $this->actingAs($seller)->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload($tenant, [
                'plan_id' => $planId,
                'subscription_status' => SubscriptionStatus::Ativa->value,
            ]));
        }

        $this->assertSame(1, SubscriptionChangeRequest::pending()->count());
    }

    public function test_the_pending_list_reaches_the_financial_screen(): void
    {
        [$seller, $partner] = $this->seller();
        $tenant = $this->sold($partner);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'active' => true]);

        $this->actingAs($seller)->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload($tenant, [
            'plan_id' => $this->pro->id,
            'subscription_status' => SubscriptionStatus::Ativa->value,
        ]));

        $this->actingAs($admin)
            ->get('http://localhost/admin/financeiro')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('pendingChanges', 1)
                ->where('pendingChanges.0.tenant.name', 'Cliente')
                ->where('pendingChanges.0.requested_by', $seller->name)
                ->has('pendingChanges.0.lines', 2));
    }

    public function test_a_seller_cannot_approve(): void
    {
        [$seller, $partner] = $this->seller();
        $tenant = $this->sold($partner);

        $this->actingAs($seller)->put("http://localhost/admin/tenants/{$tenant->id}", $this->payload($tenant, [
            'plan_id' => $this->pro->id,
            'subscription_status' => SubscriptionStatus::Ativa->value,
        ]));

        $request = SubscriptionChangeRequest::firstOrFail();

        $this->actingAs($seller)
            ->post("http://localhost/admin/financeiro/alteracoes/{$request->id}/aprovar")
            ->assertForbidden();

        $this->assertSame(ChangeRequestStatus::Pendente, $request->refresh()->status);
    }
}
