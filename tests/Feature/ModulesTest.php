<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\PromotionDiscountType;
use App\Enums\PromotionWindow;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClubService;
use App\Services\PaymentAlertService;
use App\Services\PromotionService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ModulesTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function modules(array $overrides = []): array
    {
        return ['modules' => array_merge([
            'club' => true,
            'promotions' => true,
            'announcements' => true,
            'payments' => true,
            'reviews' => true,
            'assistant' => true,
        ], $overrides)];
    }

    protected function save(Tenant $tenant, User $owner, array $overrides)
    {
        app(TenantContext::class)->set(null);

        return $this->actingAs($owner)->put($this->tenantUrl($tenant, '/painel/configuracoes/modulos'), $this->modules($overrides));
    }

    public function test_every_module_starts_on_and_the_owner_sees_the_tab(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, '/painel/configuracoes?aba=modules'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('modules', 6)
                ->where('modules.0.key', 'club')
                ->where('modules.0.enabled', true)
                ->where('tenant.modules.promotions', true));
    }

    public function test_turning_off_promotions_hides_the_screen_and_stops_every_discount(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $service = $this->makeService($tenant, 1, ['price' => 100]);
        app(TenantContext::class)->set($tenant);
        $today = CarbonImmutable::now($tenant->timezone);
        app(PromotionService::class)->create([
            'name' => 'Semana boa',
            'discount_type' => PromotionDiscountType::Percentual->value,
            'discount_value' => 20,
            'applies_by' => PromotionWindow::Atendimento->value,
            'starts_on' => $today->toDateString(),
            'ends_on' => $today->addDays(30)->toDateString(),
            'active' => true,
            'service_ids' => [],
        ]);

        $this->save($tenant, $owner, ['promotions' => false])->assertRedirect();
        $tenant->refresh();

        $this->assertFalse($tenant->usesModule('promotions'));
        $this->assertSame([], app(PromotionService::class)->publicPromotions($tenant));
        $this->assertNull(app(PromotionService::class)->apply($tenant, [['service_id' => $service->id, 'total' => 100]], $this->nextWeekday()));

        app(TenantContext::class)->set(null);
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/promocoes'))->assertNotFound();
        app(TenantContext::class)->set(null);
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tenant.modules.promotions', false));
    }

    public function test_the_club_cannot_be_turned_off_while_someone_pays_for_it(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $service = $this->makeService($tenant);
        app(TenantContext::class)->set($tenant);
        $plan = app(ClubService::class)->create(['name' => 'Clube', 'price' => 100, 'uses_per_cycle' => 4, 'active' => true, 'service_ids' => [$service->id]]);
        $membership = app(ClubService::class)->enroll(Customer::create(['tenant_id' => $tenant->id, 'phone' => '11987654321', 'name' => 'Ana']), $plan);

        $this->save($tenant, $owner, ['club' => false])->assertSessionHasErrors('modules.club');
        $this->assertTrue($tenant->refresh()->usesModule('club'));

        app(TenantContext::class)->set($tenant);
        app(ClubService::class)->changeStatus($membership, \App\Enums\ClubMembershipStatus::Cancelada);

        $this->save($tenant, $owner, ['club' => false])->assertSessionHasNoErrors();
        $tenant->refresh();

        $this->assertSame([], app(ClubService::class)->publicPlans($tenant));
        app(TenantContext::class)->set(null);
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/clube'))->assertNotFound();
    }

    public function test_reviews_and_payments_follow_the_switch(): void
    {
        $tenant = $this->makeTenant(['payment_alerts_enabled' => true, 'payment_alert_hours' => 1]);
        $owner = $this->makeOwner($tenant);
        $service = $this->makeService($tenant);
        Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'status' => AppointmentStatus::Concluido,
            'price' => 50,
            'updated_at' => now()->subDay(),
        ]);

        $this->save($tenant, $owner, ['reviews' => false, 'payments' => false])->assertRedirect();
        $tenant->refresh();

        $this->assertFalse((bool) $tenant->reviews_enabled);
        $this->assertSame(0, app(PaymentAlertService::class)->dispatchDue($tenant));

        app(TenantContext::class)->set(null);
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/cobrancas'))->assertNotFound();
        app(TenantContext::class)->set(null);
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/avaliacoes'))->assertNotFound();

        $this->save($tenant, $owner, [])->assertRedirect();
        $this->assertTrue($tenant->refresh()->usesModule('payments'));
        $this->assertTrue($tenant->usesModule('reviews'));
        $this->assertNull($tenant->disabled_modules);
    }

    public function test_staff_cannot_change_modules(): void
    {
        $tenant = $this->makeTenant();

        $this->save($tenant, User::factory()->staffOf($tenant)->create(), ['club' => false])->assertForbidden();
        $this->assertTrue($tenant->refresh()->usesModule('club'));
    }
}
