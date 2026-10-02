<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class PlanCrudTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'active' => true]);
    }

    public function test_admin_creates_a_plan_with_limits(): void
    {
        $this->actingAs($this->admin())
            ->post('http://localhost/admin/financeiro/planos', [
                'name' => 'Essencial',
                'price' => 99.9,
                'referral_max_percent' => 20,
                'max_professionals' => 5,
                'max_locations' => 2,
                'active' => true,
            ])
            ->assertRedirect();

        $plan = Plan::where('name', 'Essencial')->firstOrFail();

        $this->assertSame(5, $plan->max_professionals);
        $this->assertSame(2, $plan->max_locations);
        $this->assertSame(20, $plan->referral_max_percent);
        $this->assertSame(0.0, (float) $plan->commission);
    }

    public function test_admin_edits_a_plan_and_its_limits(): void
    {
        $plan = Plan::create([
            'name' => 'Essencial', 'slug' => 'essencial', 'price' => 99.9,
            'commission' => 19.9, 'max_professionals' => 5, 'max_locations' => 2, 'active' => true,
        ]);

        $this->actingAs($this->admin())
            ->put("http://localhost/admin/financeiro/planos/{$plan->id}", [
                'name' => 'Essencial Plus',
                'price' => 129.9,
                'referral_max_percent' => 30,
                'max_professionals' => 10,
                'max_locations' => null,
                'active' => true,
            ])
            ->assertRedirect();

        $plan->refresh();

        $this->assertSame('Essencial Plus', $plan->name);
        $this->assertSame(30, $plan->referral_max_percent);
        $this->assertSame(10, $plan->max_professionals);
        $this->assertNull($plan->max_locations);
    }

    public function test_limits_travel_to_the_screen(): void
    {
        Plan::create([
            'name' => 'Essencial', 'slug' => 'essencial', 'price' => 99.9,
            'commission' => 19.9, 'max_professionals' => 5, 'max_locations' => null, 'active' => true,
        ]);

        $this->actingAs($this->admin())
            ->get('http://localhost/admin/financeiro')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('plans.0.max_professionals', 5)
                ->where('plans.0.max_locations', null));
    }

    public function test_a_plan_without_limits_is_saved_as_unlimited(): void
    {
        $this->actingAs($this->admin())
            ->post('http://localhost/admin/financeiro/planos', [
                'name' => 'Sem limite',
                'price' => 199,
                'referral_max_percent' => 50,
                'active' => true,
            ])
            ->assertRedirect();

        $plan = Plan::where('name', 'Sem limite')->firstOrFail();

        $this->assertNull($plan->max_professionals);
        $this->assertNull($plan->max_locations);
    }

    public function test_limit_below_one_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post('http://localhost/admin/financeiro/planos', [
                'name' => 'Invalido',
                'price' => 10,
                'referral_max_percent' => 20,
                'max_professionals' => 0,
                'active' => true,
            ])
            ->assertSessionHasErrors('max_professionals');
    }
}
