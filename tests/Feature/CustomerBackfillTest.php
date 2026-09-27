<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Support\CustomerBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

class CustomerBackfillTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function raw(Tenant $tenant, string $phone, string $name, string $date, array $extra = []): int
    {
        return DB::table('appointments')->insertGetId(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'code' => strtoupper(Str::random(8)),
            'customer_name' => $name,
            'customer_phone' => $phone,
            'customer_email' => null,
            'scheduled_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'slots' => 1,
            'price' => 50,
            'status' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ], $extra));
    }

    protected function customerOf(int $appointmentId): ?object
    {
        $customerId = DB::table('appointments')->where('id', $appointmentId)->value('customer_id');

        return $customerId ? DB::table('customers')->find($customerId) : null;
    }

    public function test_dirty_phones_become_the_right_customers(): void
    {
        $tenant = $this->makeTenant();

        $masked = $this->raw($tenant, '(67) 99999-0001', 'Juliana', '2026-01-10');
        $plain = $this->raw($tenant, '67999990001', 'Juliana', '2026-02-10');
        $country = $this->raw($tenant, '+55 67 99999-0001', 'Juliana', '2026-03-10');
        $oldMobile = $this->raw($tenant, '(67) 9999-0002', 'Marcos', '2026-01-05');
        $newMobile = $this->raw($tenant, '(67) 99999-0002', 'Marcos Silva', '2026-02-05');
        $landline = $this->raw($tenant, '(11) 3333-1010', 'Loja do Centro', '2026-01-01');

        $result = (new CustomerBackfill)->run();

        $this->assertSame(3, $result['customers_created']);
        $this->assertSame(6, $result['appointments_linked']);
        $this->assertSame(0, $result['skipped']);

        $juliana = $this->customerOf($masked);
        $this->assertSame('67999990001', $juliana->phone);
        $this->assertSame($juliana->id, $this->customerOf($plain)->id);
        $this->assertSame($juliana->id, $this->customerOf($country)->id);

        $marcos = $this->customerOf($oldMobile);
        $this->assertSame('67999990002', $marcos->phone);
        $this->assertSame($marcos->id, $this->customerOf($newMobile)->id);

        $this->assertSame('1133331010', $this->customerOf($landline)->phone);
    }

    public function test_name_is_the_latest_and_email_the_latest_filled(): void
    {
        $tenant = $this->makeTenant();

        $this->raw($tenant, '67999990001', 'Ju', '2026-01-10', ['customer_email' => 'antigo@exemplo.com']);
        $this->raw($tenant, '67999990001', 'Juliana', '2026-02-10', ['customer_email' => 'novo@exemplo.com']);
        $latest = $this->raw($tenant, '67999990001', 'Juliana Alves', '2026-03-10', ['start_time' => '09:00:00']);

        (new CustomerBackfill)->run();

        $customer = $this->customerOf($latest);

        $this->assertSame('Juliana Alves', $customer->name);
        $this->assertSame('novo@exemplo.com', $customer->email);
    }

    public function test_short_phones_are_left_without_customer_and_counted(): void
    {
        $tenant = $this->makeTenant();

        $short = $this->raw($tenant, '9966-0001', 'Sem DDD', '2026-01-10');
        $this->raw($tenant, '67999990001', 'Juliana', '2026-01-10');

        $result = (new CustomerBackfill)->run();

        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['customers_created']);
        $this->assertNull($this->customerOf($short));
    }

    public function test_it_is_idempotent(): void
    {
        $tenant = $this->makeTenant();

        $this->raw($tenant, '(67) 99999-0001', 'Juliana', '2026-01-10');
        $this->raw($tenant, '(67) 9999-0002', 'Marcos', '2026-01-10');
        $this->raw($tenant, '123', 'Curto', '2026-01-10');

        $first = (new CustomerBackfill)->run();
        $snapshot = DB::table('appointments')->orderBy('id')->pluck('customer_id', 'id')->all();

        $second = (new CustomerBackfill)->run();

        $this->assertSame(2, $first['customers_created']);
        $this->assertSame(0, $second['customers_created']);
        $this->assertSame(0, $second['appointments_linked']);
        $this->assertSame(1, $second['skipped']);
        $this->assertSame(2, DB::table('customers')->count());
        $this->assertSame($snapshot, DB::table('appointments')->orderBy('id')->pluck('customer_id', 'id')->all());
    }

    public function test_it_includes_deleted_appointments_and_keeps_businesses_apart(): void
    {
        $barbershop = $this->makeTenant(['slug' => 'barbearia']);
        $salon = $this->makeTenant(['slug' => 'salao']);

        $deleted = $this->raw($barbershop, '67999990001', 'Juliana', '2026-01-10', ['deleted_at' => now()]);
        $other = $this->raw($salon, '67999990001', 'Juliana', '2026-01-10');

        (new CustomerBackfill)->run();

        $this->assertNotNull($this->customerOf($deleted));
        $this->assertNotSame($this->customerOf($deleted)->id, $this->customerOf($other)->id);
        $this->assertSame(2, DB::table('customers')->count());
    }

    public function test_series_are_linked_too(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $seriesId = DB::table('appointment_series')->insertGetId([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'customer_name' => 'Cliente Fixo',
            'customer_phone' => '(67) 9999-0002',
            'frequency' => 1,
            'occurrences' => 4,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-22',
            'start_time' => '10:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $appointment = $this->raw($tenant, '67999990002', 'Cliente Fixo', '2026-01-01', ['series_id' => $seriesId]);

        $result = (new CustomerBackfill)->run();

        $this->assertSame(1, $result['series_linked']);
        $this->assertSame(
            $this->customerOf($appointment)->id,
            DB::table('appointment_series')->where('id', $seriesId)->value('customer_id')
        );
    }

    public function test_the_command_reports_what_it_did(): void
    {
        $tenant = $this->makeTenant();
        $this->raw($tenant, '67999990001', 'Juliana', '2026-01-10');
        $this->raw($tenant, '12', 'Curto', '2026-01-10');

        $this->artisan('marcai:clientes')
            ->expectsOutput('Clientes criados: 1')
            ->expectsOutput('Agendamentos ligados: 1')
            ->expectsOutput('Agendamentos sem telefone válido (ficaram sem cliente): 1')
            ->assertSuccessful();
    }
}
