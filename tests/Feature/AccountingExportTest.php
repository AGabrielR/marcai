<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClubService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AccountingExportTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function appointment(Tenant $tenant, Service $service, string $date, AppointmentStatus $status, float $price, array $extra = []): Appointment
    {
        return Appointment::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(11) 98765-4321',
            'scheduled_date' => $date,
            'status' => $status,
            'price' => $price,
        ], $extra));
    }

    protected function month(Tenant $tenant): CarbonImmutable
    {
        return CarbonImmutable::now($tenant->timezone)->subMonthNoOverflow()->startOfMonth();
    }

    public function test_the_spreadsheet_has_what_came_in_and_no_customer_data(): void
    {
        $tenant = $this->makeTenant();
        app(TenantContext::class)->set($tenant);
        $service = $this->makeService($tenant, 1, ['name' => '=Brow Lamination']);
        $month = $this->month($tenant);

        $this->appointment($tenant, $service, $month->addDays(2)->toDateString(), AppointmentStatus::Concluido, 120, ['payment_method' => PaymentMethod::Pix, 'paid_at' => $month->addDays(2)]);
        $this->appointment($tenant, $service, $month->addDays(3)->toDateString(), AppointmentStatus::Cancelado, 80);
        $this->appointment($tenant, $service, $month->addDays(4)->toDateString(), AppointmentStatus::Confirmado, 70);
        $this->appointment($tenant, $service, $month->subDay()->toDateString(), AppointmentStatus::Concluido, 999);

        $customer = Customer::create(['tenant_id' => $tenant->id, 'phone' => '11987654321', 'name' => 'Juliana Alves']);
        $plan = app(ClubService::class)->create(['name' => 'Cílios sempre', 'price' => 90, 'uses_per_cycle' => 2, 'active' => true, 'service_ids' => [$service->id]]);
        $membership = app(ClubService::class)->enroll($customer, $plan, ['started_on' => $month->toDateString()]);
        ClubCharge::withoutGlobalScope('tenant')->where('club_membership_id', $membership->id)->delete();
        ClubCharge::create([
            'tenant_id' => $tenant->id,
            'club_membership_id' => $membership->id,
            'period_start' => $month->toDateString(),
            'period_end' => $month->endOfMonth()->toDateString(),
            'amount' => 90,
            'paid_at' => $month->addDays(5)->setTimezone(config('app.timezone')),
        ]);

        $response = $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/relatorios/planilha?periodo='.$month->format('Y-m')))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $response->getContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=Brow Lamination", $csv);
        $this->assertStringContainsString('120,00;Pix', $csv);
        $this->assertStringContainsString('Mensalidade · Cílios sempre', $csv);
        $this->assertStringContainsString(';Total;;210,00', $csv);
        $this->assertStringNotContainsString('999', $csv);
        $this->assertStringNotContainsString('Juliana', $csv);
        $this->assertStringNotContainsString('98765', $csv);
    }

    public function test_the_monthly_report_puts_services_and_products_in_the_right_section(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $month = $this->month($tenant);
        $this->appointment($tenant, $service, $month->addDay()->toDateString(), AppointmentStatus::Concluido, 150);

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/relatorios/receitas-do-mes?mes='.$month->format('Y-m')))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Reports/Monthly')
                ->where('report.services', 150)
                ->where('report.products', 0)
                ->where('report.total', 150)
                ->where('report.count', 1));

        $bakery = $this->makeTenant(['slug' => 'doceria', 'mode' => TenantMode::Produtos]);
        $product = $this->makeService($bakery);
        $this->appointment($bakery, $product, $month->addDay()->toDateString(), AppointmentStatus::Concluido, 80);

        $this->actingAs($this->makeOwner($bakery, ['email' => 'doceria@exemplo.com']))
            ->get($this->tenantUrl($bakery, '/painel/relatorios/receitas-do-mes?mes='.$month->format('Y-m')))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.sells_products', true)
                ->where('report.products', 80)
                ->where('report.services', 0));
    }

    public function test_only_the_owner_exports_and_only_listed_periods(): void
    {
        $tenant = $this->makeTenant();
        $month = $this->month($tenant)->format('Y-m');
        $staff = User::factory()->staffOf($tenant)->create();

        $this->actingAs($staff)->get($this->tenantUrl($tenant, "/painel/relatorios/planilha?periodo={$month}"))->assertForbidden();
        $this->actingAs($staff)->get($this->tenantUrl($tenant, "/painel/relatorios/receitas-do-mes?mes={$month}"))->assertForbidden();

        $owner = $this->makeOwner($tenant);
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/relatorios/planilha?periodo=2019-01'))->assertSessionHasErrors('periodo');
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/relatorios/receitas-do-mes?mes='.now()->year))->assertSessionHasErrors('mes');
        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/relatorios/planilha?periodo='.now()->year))->assertOk();
    }
}
