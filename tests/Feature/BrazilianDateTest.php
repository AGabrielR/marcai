<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class BrazilianDateTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_payment_dates_carry_day_month_year_and_time(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $service = $this->makeService($tenant);

        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'status' => AppointmentStatus::Concluido,
            'paid_at' => now(),
            'payment_method' => PaymentMethod::Pix,
            'charged_at' => now(),
        ]);

        $this->assertMatchesRegularExpression(
            '#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}$#',
            app(\App\Services\AppointmentService::class)->format($appointment->refresh())['paid_at']
        );

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/cobrancas'))
            ->assertOk();
    }

    public function test_review_date_carries_the_time(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $service = $this->makeService($tenant);

        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
        ]);

        \App\Models\Review::create([
            'tenant_id' => $tenant->id,
            'appointment_id' => $appointment->id,
            'author' => \App\Enums\ReviewAuthor::Cliente,
            'score' => 10,
        ]);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/avaliacoes'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('reviews.0.created_at', fn ($value) => (bool) preg_match(
                    '#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}$#',
                    $value
                )));
    }
}
