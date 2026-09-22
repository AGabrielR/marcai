<?php

namespace Tests\Feature;

use App\Enums\ReviewAuthor;
use App\Models\Appointment;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ReviewTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function bookedAppointment($tenant): Appointment
    {
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
        ])->assertRedirect();

        return Appointment::withoutGlobalScope('tenant')->firstOrFail();
    }

    public function test_enps_is_promoters_minus_detractors(): void
    {
        $tenant = $this->makeTenant();

        Review::factory()->count(6)->score(10)->create(['tenant_id' => $tenant->id]);
        Review::factory()->count(2)->score(8)->create(['tenant_id' => $tenant->id]);
        Review::factory()->count(2)->score(3)->create(['tenant_id' => $tenant->id]);

        $summary = app(ReviewService::class)->summary(
            Review::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)
        );

        $this->assertSame(10, $summary['total']);
        $this->assertSame(6, $summary['promoters']);
        $this->assertSame(2, $summary['passives']);
        $this->assertSame(2, $summary['detractors']);
        $this->assertSame(40, $summary['enps']);
    }

    public function test_summary_is_null_when_there_are_no_reviews(): void
    {
        $tenant = $this->makeTenant();

        $summary = app(ReviewService::class)->summary(
            Review::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)
        );

        $this->assertSame(0, $summary['total']);
        $this->assertNull($summary['enps']);
    }

    public function test_customer_can_review_an_appointment(): void
    {
        $tenant = $this->makeTenant();
        $appointment = $this->bookedAppointment($tenant);

        $this->post($this->tenantUrl($tenant, "/avaliacao/{$appointment->code}"), [
            'score' => 9,
            'ease_score' => 10,
            'system_score' => 8,
            'features_score' => 7,
            'comment' => 'Muito prático.',
        ])->assertRedirect(route('booking.confirmation', $appointment->code));

        $review = Review::withoutGlobalScope('tenant')->firstOrFail();

        $this->assertSame(ReviewAuthor::Cliente, $review->author);
        $this->assertSame($appointment->id, $review->appointment_id);
        $this->assertSame('Marina Alves', $review->author_name);
        $this->assertSame(9, $review->score);
    }

    public function test_the_same_appointment_cannot_be_reviewed_twice(): void
    {
        $tenant = $this->makeTenant();
        $appointment = $this->bookedAppointment($tenant);

        $this->post($this->tenantUrl($tenant, "/avaliacao/{$appointment->code}"), ['score' => 9]);
        $this->post($this->tenantUrl($tenant, "/avaliacao/{$appointment->code}"), ['score' => 2]);

        $this->assertSame(1, Review::withoutGlobalScope('tenant')->count());
        $this->assertSame(9, Review::withoutGlobalScope('tenant')->first()->score);
    }

    public function test_score_outside_the_range_is_rejected(): void
    {
        $tenant = $this->makeTenant();
        $appointment = $this->bookedAppointment($tenant);

        $this->from($this->tenantUrl($tenant, "/avaliacao/{$appointment->code}"))
            ->post($this->tenantUrl($tenant, "/avaliacao/{$appointment->code}"), ['score' => 11])
            ->assertSessionHasErrors('score');

        $this->assertSame(0, Review::withoutGlobalScope('tenant')->count());
    }

    public function test_review_page_is_hidden_when_the_tenant_turns_it_off(): void
    {
        $tenant = $this->makeTenant(['reviews_enabled' => false]);
        $appointment = $this->bookedAppointment($tenant);

        $this->get($this->tenantUrl($tenant, "/avaliacao/{$appointment->code}"))->assertNotFound();

        $this->get($this->tenantUrl($tenant, "/agendamento/{$appointment->code}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canReview', false));
    }

    public function test_tenant_can_review_the_system(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/avaliacoes'), [
                'score' => 10,
                'ease_score' => 9,
                'comment' => 'Resolve meu dia a dia.',
            ])
            ->assertRedirect();

        $review = Review::withoutGlobalScope('tenant')->firstOrFail();

        $this->assertSame(ReviewAuthor::Tenant, $review->author);
        $this->assertSame($owner->name, $review->author_name);
        $this->assertNull($review->appointment_id);
    }

    public function test_reviews_never_leak_between_tenants(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'manicure']);

        Review::factory()->score(10)->create(['tenant_id' => $tenant->id, 'author_name' => 'Minha']);
        Review::factory()->score(1)->create(['tenant_id' => $other->id, 'author_name' => 'Alheia']);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/avaliacoes'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Reviews/Index')
                ->has('reviews', 1)
                ->where('reviews.0.author_name', 'Minha'));
    }

    public function test_admin_report_splits_customer_and_tenant_reviews(): void
    {
        $tenant = $this->makeTenant();

        Review::factory()->count(2)->score(10)->create(['tenant_id' => $tenant->id]);
        Review::factory()->score(10)->fromTenant()->create(['tenant_id' => $tenant->id]);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('http://localhost/admin/relatorios')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('reviews.customers.total', 2)
                ->where('reviews.tenants.total', 1)
                ->has('reviews.by_tenant', 1));
    }
}
