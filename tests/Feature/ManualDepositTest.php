<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\BookingChannel;
use App\Events\QuoteAlert;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CustomerService;
use App\Services\DepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ManualDepositTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $owner;

    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->tenant = $this->makeTenant([
            'pix_key' => 'studio@pix.com',
            'pix_name' => 'Studio Bella',
            'manual_deposit_enabled' => true,
            'manual_deposit_percent' => 30,
            'manual_deposit_hours' => 2,
        ]);
        $this->owner = $this->makeOwner($this->tenant);
        $this->service = $this->makeService($this->tenant, 1, ['price' => 100]);
    }

    protected function book(string $time = '10:00'): Appointment
    {
        $this->post($this->tenantUrl($this->tenant, '/agendar'), [
            'service_id' => $this->service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => $time,
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(11) 98765-4321',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Appointment::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    protected function receipt(Appointment $appointment)
    {
        return $this->post($this->tenantUrl($this->tenant, "/agendamento/{$appointment->code}/comprovante"), [
            'receipt' => UploadedFile::fake()->image('pix.jpg'),
        ]);
    }

    public function test_booking_from_the_site_waits_for_the_deposit(): void
    {
        $appointment = $this->book();

        $this->assertSame(AppointmentStatus::Pendente, $appointment->status);
        $this->assertSame(30.0, (float) $appointment->deposit_requested);
        $this->assertNotNull($appointment->deposit_due_at);

        $this->get($this->tenantUrl($this->tenant, "/agendamento/{$appointment->code}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('deposit.state', 'waiting')
                ->where('deposit.amount', 30)
                ->where('deposit.pix_key', 'studio@pix.com')
                ->where('deposit.pix_name', 'Studio Bella'));
    }

    public function test_a_fixed_deposit_never_exceeds_the_price(): void
    {
        $this->tenant->update(['manual_deposit_percent' => null, 'manual_deposit_fixed' => 150]);

        $this->assertSame(100.0, (float) $this->book()->deposit_requested);
    }

    public function test_no_deposit_when_off_without_pix_key_or_from_the_panel(): void
    {
        $this->tenant->update(['manual_deposit_enabled' => false]);
        $this->assertNull($this->book('10:00')->deposit_requested);

        $this->tenant->update(['manual_deposit_enabled' => true, 'pix_key' => null]);
        $this->assertNull($this->book('11:00')->deposit_requested);

        $this->tenant->update(['pix_key' => 'studio@pix.com']);
        $panel = Appointment::factory()->create(['tenant_id' => $this->tenant->id, 'service_id' => $this->service->id, 'channel' => BookingChannel::Painel, 'status' => AppointmentStatus::Pendente]);
        $this->assertNull(app(DepositService::class)->holdIfRequired($panel)->deposit_requested);
    }

    public function test_the_receipt_is_stored_privately_and_the_owner_is_told(): void
    {
        Event::fake([QuoteAlert::class]);
        $appointment = $this->book();

        $this->receipt($appointment)->assertSessionHasNoErrors();
        $first = $appointment->fresh()->deposit_proof_path;
        $this->receipt($appointment)->assertSessionHasNoErrors();
        $appointment->refresh();

        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($appointment->deposit_proof_path);
        $this->assertStringStartsWith("deposits/{$this->tenant->id}/{$appointment->id}/", $appointment->deposit_proof_path);
        $this->assertSame('sent', app(DepositService::class)->state($appointment));
        Event::assertDispatched(QuoteAlert::class, fn (QuoteAlert $alert) => str_contains($alert->url, "abrir={$appointment->id}"));
    }

    public function test_the_owner_confirms_or_refuses_and_staff_cannot(): void
    {
        $appointment = $this->book();
        $this->receipt($appointment);

        $staff = User::factory()->staffOf($this->tenant)->create();
        $this->actingAs($staff)->patch($this->tenantUrl($this->tenant, "/painel/agendamentos/{$appointment->id}/sinal/confirmar"))->assertForbidden();
        $this->actingAs($staff)->get($this->tenantUrl($this->tenant, "/painel/agendamentos/{$appointment->id}/sinal/comprovante"))->assertForbidden();

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, "/painel/agendamentos/{$appointment->id}/sinal/comprovante"))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "/painel/agendamentos/{$appointment->id}/sinal/recusar"))->assertSessionHasNoErrors();
        $appointment->refresh();
        $this->assertSame('refused', app(DepositService::class)->state($appointment));
        $this->assertTrue($appointment->deposit_due_at->gte(now()->addHours(DepositService::REFUSED_GRACE_HOURS)->subMinute()));

        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "/painel/agendamentos/{$appointment->id}/sinal/confirmar"))->assertSessionHasNoErrors();
        $appointment->refresh();
        $this->assertSame(AppointmentStatus::Confirmado, $appointment->status);
        $this->assertSame(30.0, (float) $appointment->deposit_paid);
        $this->assertSame(70.0, $appointment->amountToCharge());
    }

    public function test_the_hold_expires_only_without_a_receipt(): void
    {
        $waiting = $this->book('10:00');
        $sent = $this->book('11:00');
        $this->receipt($sent);
        Appointment::withoutGlobalScope('tenant')->whereKey([$waiting->id, $sent->id])->update(['deposit_due_at' => now()->subMinute()]);

        $this->artisan('marcai:orcamentos-sinal')->assertSuccessful();

        $this->assertSame(AppointmentStatus::Cancelado, $waiting->fresh()->status);
        $this->assertSame(AppointmentStatus::Pendente, $sent->fresh()->status);
    }

    public function test_settings_need_a_pix_key_and_an_amount(): void
    {
        $tenant = $this->makeTenant(['slug' => 'outro']);
        $owner = $this->makeOwner($tenant);
        $url = $this->tenantUrl($tenant, '/painel/configuracoes/sinal');

        $this->actingAs($owner)->put($url, ['manual_deposit_enabled' => true, 'manual_deposit_type' => 'percent', 'manual_deposit_percent' => 30, 'manual_deposit_hours' => 2])
            ->assertSessionHasErrors('pix_key');

        $this->actingAs($owner)->put($url, ['manual_deposit_enabled' => true, 'manual_deposit_type' => 'fixed', 'manual_deposit_hours' => 2, 'pix_key' => 'a@b.com'])
            ->assertSessionHasErrors('manual_deposit_fixed');

        $this->actingAs($owner)->put($url, ['manual_deposit_enabled' => true, 'manual_deposit_type' => 'fixed', 'manual_deposit_fixed' => 25, 'manual_deposit_hours' => 6, 'pix_key' => 'a@b.com', 'pix_name' => 'Ana'])
            ->assertSessionHasNoErrors();

        $tenant->refresh();
        $this->assertTrue($tenant->manual_deposit_enabled);
        $this->assertSame(25.0, (float) $tenant->manual_deposit_fixed);
        $this->assertNull($tenant->manual_deposit_percent);
        $this->assertSame(6, $tenant->manual_deposit_hours);
        $this->assertSame('a@b.com', $tenant->pix_key);
    }

    public function test_removing_the_customer_deletes_the_receipt(): void
    {
        $appointment = $this->book();
        $this->receipt($appointment);
        $path = $appointment->fresh()->deposit_proof_path;

        app(CustomerService::class)->anonymizeHistory([$appointment->fresh()->customer_id]);

        Storage::disk('local')->assertMissing($path);
        $this->assertNull($appointment->fresh()->deposit_proof_path);
    }
}
