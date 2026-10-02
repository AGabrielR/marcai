<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\BillingService;
use App\Services\CommissionService;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class ReferralDiscountTest extends TenantTestCase
{
    use RefreshDatabase;

    protected ReferralService $referrals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->referrals = app(ReferralService::class);
    }

    protected function plan(): Plan
    {
        return Plan::firstOrCreate(
            ['slug' => 'essencial'],
            ['name' => 'Essencial', 'price' => 89, 'commission' => 20, 'active' => true]
        );
    }

    protected function subscribe(Tenant $tenant, ?Partner $partner = null, ?SubscriptionStatus $status = null): Subscription
    {
        return Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $this->plan()->id,
            'partner_id' => $partner?->id,
            'price' => 89,
            'commission' => 20,
            'status' => $status ?? SubscriptionStatus::Ativa,
            'started_on' => now()->toDateString(),
        ]);
    }

    protected function referTo(Tenant $host, int $howMany, bool $demo = false, ?SubscriptionStatus $status = null): void
    {
        for ($i = 0; $i < $howMany; $i++) {
            $referred = $this->makeTenant([
                'slug' => 'ind-'.$host->id.'-'.Tenant::count().'-'.$i,
                'name' => 'Indicado '.$i,
                'is_demo' => $demo,
                'referred_by_id' => $host->id,
            ]);

            $this->subscribe($referred, null, $status);
        }
    }

    public function test_each_referral_gives_ten_percent(): void
    {
        $host = $this->makeTenant(['slug' => 'anfitriao']);
        $this->subscribe($host);
        $this->referTo($host, 3);

        $this->assertSame(30, $this->referrals->discountPercent($host->refresh()));
        $this->assertSame(26.7, $this->referrals->discountFor($host));
        $this->assertSame(62.3, $this->referrals->priceAfterDiscount($host));
    }

    public function test_the_discount_stops_at_half(): void
    {
        $host = $this->makeTenant(['slug' => 'anfitriao']);
        $this->subscribe($host);
        $this->referTo($host, 9);

        $this->assertSame(50, $this->referrals->discountPercent($host->refresh()));
        $this->assertSame(44.5, $this->referrals->priceAfterDiscount($host));
    }

    public function test_the_cap_follows_the_plan(): void
    {
        $this->plan()->update(['referral_max_percent' => 20]);
        $host = $this->makeTenant(['slug' => 'anfitriao']);
        $this->subscribe($host);
        $this->referTo($host, 4);

        $this->assertSame(20, $this->referrals->discountPercent($host->refresh()));
        $this->assertSame(0, $this->referrals->summaryFor($host)['missing_to_max']);
        $this->assertSame(20, $this->referrals->summaryFor($host)['max_percent']);
    }

    public function test_a_cancelled_referral_does_not_count(): void
    {
        $host = $this->makeTenant(['slug' => 'anfitriao']);
        $this->subscribe($host);
        $this->referTo($host, 2);
        $this->referTo($host, 2, status: SubscriptionStatus::Cancelada);

        $this->assertSame(2, $this->referrals->activeReferrals($host->refresh()));
        $this->assertSame(20, $this->referrals->discountPercent($host));
    }

    public function test_a_demo_referral_does_not_count(): void
    {
        $host = $this->makeTenant(['slug' => 'anfitriao']);
        $this->subscribe($host);
        $this->referTo($host, 2);
        $this->referTo($host, 5, demo: true);

        $this->assertSame(2, $this->referrals->activeReferrals($host->refresh()));
    }

    public function test_the_discount_lowers_the_mrr(): void
    {
        $host = $this->makeTenant(['slug' => 'anfitriao']);
        $this->subscribe($host);
        $this->referTo($host, 5);

        $summary = app(BillingService::class)->summary();

        $this->assertSame(534.0, $summary['mrr_gross']);
        $this->assertSame(44.5, $summary['referral_discounts']);
        $this->assertSame(489.5, $summary['mrr']);
    }

    public function test_commission_follows_what_the_client_actually_pays(): void
    {
        $partner = Partner::create(['name' => 'Maria', 'slug' => 'maria', 'active' => true]);
        $host = $this->makeTenant(['slug' => 'anfitriao']);
        $subscription = $this->subscribe($host, $partner);
        $this->referTo($host, 5);

        $commission = app(CommissionService::class)->commissionFor($subscription->refresh());

        $this->assertSame(8.9, $commission);
        $this->assertGreaterThan($commission, $this->referrals->priceAfterDiscount($host->refresh()) - $commission);
    }

    public function test_without_referrals_nothing_changes(): void
    {
        $host = $this->makeTenant(['slug' => 'sozinho']);
        $this->subscribe($host);

        $this->assertSame(0, $this->referrals->discountPercent($host));
        $this->assertSame(89.0, $this->referrals->priceAfterDiscount($host));
    }
}
