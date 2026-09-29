<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\SubscriptionChangeRequest;
use App\Models\TelegramNotice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PlatformDigestService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PlatformDigestTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function digest(): PlatformDigestService
    {
        return app(PlatformDigestService::class);
    }

    protected function appointment(Tenant $tenant, array $attributes = []): Appointment
    {
        return Appointment::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'professional_id' => null,
            'location_id' => null,
        ], $attributes));
    }

    public function test_the_summary_counts_yesterday_and_leaves_demo_businesses_out(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-02 08:00', 'America/Sao_Paulo'));
        $yesterday = CarbonImmutable::parse('2026-10-01 15:00', 'America/Sao_Paulo');

        $real = $this->makeTenant(['slug' => 'real', 'name' => 'Salão Real', 'created_at' => $yesterday]);
        $demo = $this->makeTenant(['slug' => 'demo', 'name' => 'Demonstração', 'is_demo' => true, 'created_at' => $yesterday]);

        $this->appointment($real, ['created_at' => $yesterday, 'scheduled_date' => '2026-10-01', 'status' => AppointmentStatus::Concluido]);
        $this->appointment($real, ['created_at' => $yesterday, 'scheduled_date' => '2026-10-01', 'status' => AppointmentStatus::Cancelado]);
        $this->appointment($demo, ['created_at' => $yesterday, 'scheduled_date' => '2026-10-01', 'status' => AppointmentStatus::Concluido]);

        $summary = $this->digest()->summary();

        $this->assertStringContainsString('resumo de 01/10', $summary);
        $this->assertStringContainsString('Novos: Salão Real.', $summary);
        $this->assertStringNotContainsString('Demonstração', $summary);
        $this->assertStringContainsString('2 criados no dia; na agenda do dia, 1 concluído e 1 cancelado.', $summary);
    }

    public function test_the_first_run_only_records_what_already_exists(): void
    {
        $this->makeTenant(['slug' => 'antigo', 'name' => 'Antigo']);

        $first = $this->digest()->alerts();

        $this->assertCount(1, $first);
        $this->assertStringContainsString('Alertas de negócio ligados', $first[0]);
        $this->assertSame([], $this->digest()->alerts());
    }

    public function test_a_new_business_is_announced_once(): void
    {
        $this->makeTenant(['slug' => 'antigo']);
        $this->digest()->alerts();

        $this->makeTenant(['slug' => 'novo', 'name' => 'Barbearia Nova']);

        $alerts = $this->digest()->alerts();

        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Novo cliente: Barbearia Nova (sem plano, venda direta).', $alerts[0]);
        $this->assertSame([], $this->digest()->alerts());
    }

    public function test_a_seller_request_waiting_for_approval_is_announced_once(): void
    {
        $tenant = $this->makeTenant(['slug' => 'cliente', 'name' => 'Studio Bella']);
        $this->digest()->alerts();

        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'name' => 'Camila Ferraz', 'active' => true]);
        SubscriptionChangeRequest::create([
            'tenant_id' => $tenant->id,
            'requested_by_id' => $seller->id,
            'status' => ChangeRequestStatus::Pendente,
            'changes' => ['tenant_active' => ['from' => true, 'to' => false]],
        ]);

        $alerts = $this->digest()->alerts();

        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Aprovação pendente: Camila Ferraz pediu para Studio Bella', $alerts[0]);
        $this->assertStringContainsString('Situação do cliente: Ativo → Inativo', $alerts[0]);
        $this->assertSame([], $this->digest()->alerts());
    }

    public function test_an_idle_business_is_announced_once_per_idle_stretch(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00', 'America/Sao_Paulo'));
        $tenant = $this->makeTenant(['slug' => 'parado', 'name' => 'Salão Parado']);
        $this->appointment($tenant, ['created_at' => now()]);
        TelegramNotice::create(['key' => 'baseline']);

        $this->travelTo(CarbonImmutable::parse('2026-10-05 09:00', 'America/Sao_Paulo'));
        $this->assertSame([], array_values(array_filter($this->digest()->alerts(), fn ($line) => str_contains($line, 'dias sem'))));

        $this->travelTo(CarbonImmutable::parse('2026-10-10 09:00', 'America/Sao_Paulo'));
        $alerts = array_values(array_filter($this->digest()->alerts(), fn ($line) => str_contains($line, 'dias sem')));

        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Salão Parado está há 9 dias sem agendamento ou pedido novo (o último entrou em 01/10/2026)', $alerts[0]);
        $this->assertSame([], array_values(array_filter($this->digest()->alerts(), fn ($line) => str_contains($line, 'dias sem'))));

        $this->appointment($tenant, ['created_at' => now()]);
        $this->travelTo(CarbonImmutable::parse('2026-10-18 09:00', 'America/Sao_Paulo'));
        $this->assertCount(1, array_filter($this->digest()->alerts(), fn ($line) => str_contains($line, 'dias sem')));
    }
}
