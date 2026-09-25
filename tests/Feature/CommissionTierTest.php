<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\CommissionTier;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class CommissionTierTest extends TenantTestCase
{
    use RefreshDatabase;

    protected CommissionService $commissions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->commissions = app(CommissionService::class);
    }

    protected function plan(): Plan
    {
        return Plan::firstOrCreate(
            ['slug' => 'essencial'],
            ['name' => 'Essencial', 'price' => 89, 'commission' => 20, 'active' => true]
        );
    }

    protected function sell(Partner $partner, int $howMany, bool $demo = false): void
    {
        $plan = $this->plan();

        for ($i = 0; $i < $howMany; $i++) {
            $tenant = $this->makeTenant([
                'slug' => 'cli-'.$partner->id.'-'.($demo ? 'd' : 'r').'-'.$i,
                'name' => 'Cliente '.$i,
                'is_demo' => $demo,
            ]);

            Subscription::create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'partner_id' => $partner->id,
                'price' => 89,
                'commission' => 20,
                'status' => SubscriptionStatus::Ativa,
                'started_on' => now()->toDateString(),
            ]);
        }
    }

    protected function partner(): Partner
    {
        return Partner::create(['name' => 'Maria', 'slug' => 'maria-'.uniqid(), 'active' => true]);
    }

    public function test_the_four_tiers_come_from_the_migration(): void
    {
        $this->assertEquals(
            [[1, 20.0], [6, 25.0], [16, 30.0], [31, 35.0]],
            CommissionTier::ordered()->get()
                ->map(fn ($t) => [$t->min_clients, (float) $t->percent])
                ->all()
        );
    }

    public function test_five_clients_stay_on_the_first_tier(): void
    {
        $partner = $this->partner();
        $this->sell($partner, 5);

        $this->assertSame(20.0, $this->commissions->percentFor($partner));
    }

    public function test_the_sixth_client_lifts_the_whole_portfolio(): void
    {
        $partner = $this->partner();
        $this->sell($partner, 6);

        $this->assertSame(25.0, $this->commissions->percentFor($partner));

        $subscription = Subscription::where('partner_id', $partner->id)->first();

        $this->assertSame(22.25, $this->commissions->commissionFor($subscription));
    }

    public function test_ten_clients_beat_the_old_flat_commission(): void
    {
        $partner = $this->partner();
        $this->sell($partner, 10);

        $total = Subscription::where('partner_id', $partner->id)
            ->get()
            ->sum(fn ($s) => $this->commissions->commissionFor($s));

        $this->assertSame(222.5, round($total, 2));
        $this->assertGreaterThan(200, $total);
    }

    public function test_demo_clients_do_not_push_the_tier_up(): void
    {
        $partner = $this->partner();
        $this->sell($partner, 5);
        $this->sell($partner, 10, demo: true);

        $this->assertSame(5, $this->commissions->activeClients($partner));
        $this->assertSame(20.0, $this->commissions->percentFor($partner));
    }

    public function test_a_cancelled_client_drops_out_of_the_count(): void
    {
        $partner = $this->partner();
        $this->sell($partner, 6);

        $this->assertSame(25.0, $this->commissions->percentFor($partner));

        Subscription::where('partner_id', $partner->id)
            ->first()
            ->update(['status' => SubscriptionStatus::Cancelada]);

        $this->assertSame(20.0, $this->commissions->percentFor($partner));
    }

    public function test_a_direct_sale_pays_no_commission(): void
    {
        $tenant = $this->makeTenant(['slug' => 'direto']);

        $subscription = Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $this->plan()->id,
            'partner_id' => null,
            'price' => 119,
            'commission' => 0,
            'status' => SubscriptionStatus::Ativa,
            'started_on' => now()->toDateString(),
        ]);

        $this->assertSame(0.0, $this->commissions->commissionFor($subscription));
    }

    public function test_the_progress_shows_how_many_are_missing(): void
    {
        $partner = $this->partner();
        $this->sell($partner, 4);

        $progress = $this->commissions->progressFor($partner);

        $this->assertSame(4, $progress['clients']);
        $this->assertSame(20.0, $progress['tier']['percent']);
        $this->assertSame(2, $progress['next_tier']['missing']);
        $this->assertSame(25.0, $progress['next_tier']['percent']);
    }

    public function test_the_top_tier_has_no_next(): void
    {
        $partner = $this->partner();
        $this->sell($partner, 31);

        $progress = $this->commissions->progressFor($partner);

        $this->assertSame(35.0, $progress['tier']['percent']);
        $this->assertNull($progress['next_tier']);
    }
}
