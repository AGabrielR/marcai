<?php

namespace Tests\Feature;

use App\Enums\ChangeRequestStatus;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionChangeRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionChangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class SellerTenantRequestTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Partner $partner;

    protected User $seller;

    protected User $admin;

    protected Tenant $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->partner = Partner::create(['name' => 'Parceria Sul', 'active' => true]);

        $this->seller = User::factory()->create([
            'role' => UserRole::Vendedor, 'partner_id' => $this->partner->id,
            'tenant_id' => null, 'active' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin, 'tenant_id' => null, 'active' => true,
        ]);

        $this->client = $this->makeTenant(['slug' => 'cliente-do-vendedor', 'active' => true]);

        Subscription::create([
            'tenant_id' => $this->client->id,
            'plan_id' => Plan::create(['name' => 'Essencial', 'slug' => 'essencial', 'price' => 89, 'commission' => 20, 'active' => true])->id,
            'partner_id' => $this->partner->id,
            'status' => \App\Enums\SubscriptionStatus::Ativa,
            'price' => 89,
            'commission' => 20,
            'started_on' => now()->toDateString(),
        ]);
    }

    public function test_the_seller_cannot_deactivate_a_client_directly(): void
    {
        $this->actingAs($this->seller)->patch("/admin/tenants/{$this->client->id}/toggle");

        $this->assertTrue($this->client->fresh()->active, 'O cliente NAO pode mudar antes da aprovacao.');
        $this->assertSame(1, SubscriptionChangeRequest::pending()->count());
    }

    public function test_the_seller_cannot_change_status_demo_or_referral_through_the_edit_form(): void
    {
        $referrer = $this->makeTenant(['slug' => 'quem-indicou']);

        $this->actingAs($this->seller)->put("http://localhost/admin/tenants/{$this->client->id}", [
            'name' => $this->client->name, 'slug' => $this->client->slug, 'mode' => 1,
            'primary_color' => '#0D9488', 'secondary_color' => '#18181B', 'timezone' => 'America/Sao_Paulo',
            'slot_interval_minutes' => 30, 'min_notice_minutes' => 30, 'max_advance_days' => 60,
            'active' => false, 'is_demo' => true, 'referred_by_id' => $referrer->id,
        ])->assertSessionHasNoErrors();

        $client = $this->client->fresh();
        $this->assertTrue($client->active);
        $this->assertFalse((bool) $client->is_demo);
        $this->assertNull($client->referred_by_id);
    }

    public function test_the_seller_cannot_delete_a_client_directly(): void
    {
        $this->actingAs($this->seller)->delete("/admin/tenants/{$this->client->id}");

        $this->assertNotNull(Tenant::find($this->client->id), 'O cliente NAO pode sumir antes da aprovacao.');
        $this->assertSame(1, SubscriptionChangeRequest::pending()->count());
    }

    public function test_approving_the_deactivation_applies_it(): void
    {
        $this->actingAs($this->seller)->patch("/admin/tenants/{$this->client->id}/toggle");

        app(SubscriptionChangeService::class)->approve(SubscriptionChangeRequest::pending()->first(), $this->admin);

        $this->assertFalse($this->client->fresh()->active);
    }

    public function test_approving_the_removal_applies_it(): void
    {
        $this->actingAs($this->seller)->delete("/admin/tenants/{$this->client->id}");

        app(SubscriptionChangeService::class)->approve(SubscriptionChangeRequest::pending()->first(), $this->admin);

        $this->assertNull(Tenant::find($this->client->id));
    }

    public function test_rejecting_leaves_the_client_untouched(): void
    {
        $this->actingAs($this->seller)->delete("/admin/tenants/{$this->client->id}");

        $request = SubscriptionChangeRequest::pending()->first();
        app(SubscriptionChangeService::class)->reject($request, $this->admin, 'Não vamos excluir.');

        $this->assertNotNull(Tenant::find($this->client->id));
        $this->assertSame(ChangeRequestStatus::Recusada, $request->fresh()->status);
    }

    public function test_the_admin_still_acts_immediately(): void
    {
        $this->actingAs($this->admin)->patch("/admin/tenants/{$this->client->id}/toggle");

        $this->assertFalse($this->client->fresh()->active);
        $this->assertSame(0, SubscriptionChangeRequest::pending()->count());
    }

    public function test_the_pending_request_says_what_was_asked(): void
    {
        $this->actingAs($this->seller)->delete("/admin/tenants/{$this->client->id}");

        $described = app(SubscriptionChangeService::class)
            ->describe(SubscriptionChangeRequest::pending()->first());

        $this->assertSame('Exclusão do cliente', $described['lines'][0]['label']);
        $this->assertSame('Excluir', $described['lines'][0]['to']);
    }
}
