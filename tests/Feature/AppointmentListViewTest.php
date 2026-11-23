<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AppointmentListViewTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function book(Tenant $tenant, string $name, int $days): void
    {
        Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'customer_name' => $name,
            'scheduled_date' => CarbonImmutable::now($tenant->timezone)->addDays($days)->toDateString(),
        ]);
    }

    protected function names(string $path, Tenant $tenant): array
    {
        $names = [];

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, $path))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$names) {
                $names = [$page->toArray()['props']['view'], collect($page->toArray()['props']['appointments'])->pluck('customer_name')->all()];
            });

        return $names;
    }

    public function test_the_list_opens_on_what_is_coming_and_previous_ones_come_newest_first(): void
    {
        $tenant = $this->makeTenant(['slug' => 'agenda']);
        $this->book($tenant, 'Antiga', -10);
        $this->book($tenant, 'Ontem', -1);
        $this->book($tenant, 'Hoje', 0);
        $this->book($tenant, 'Amanha', 1);

        $this->assertSame(['proximos', ['Hoje', 'Amanha']], $this->names('/painel/agendamentos', $tenant));
        $this->assertSame(['anteriores', ['Ontem', 'Antiga']], $this->names('/painel/agendamentos?periodo=anteriores', $tenant));
    }

    public function test_a_search_or_a_date_range_still_looks_through_everything(): void
    {
        $tenant = $this->makeTenant(['slug' => 'agenda']);
        $this->book($tenant, 'Marina Antiga', -10);
        $this->book($tenant, 'Marina Futura', 3);

        $this->assertSame(['filtrado', ['Marina Antiga', 'Marina Futura']], $this->names('/painel/agendamentos?search=Marina', $tenant));
        $this->assertSame(['filtrado', ['Marina Antiga']], $this->names('/painel/agendamentos?to='.CarbonImmutable::now($tenant->timezone)->subDays(5)->toDateString(), $tenant));
    }

    public function test_opening_one_appointment_by_link_keeps_the_past_ones_in_the_list(): void
    {
        $tenant = $this->makeTenant(['slug' => 'agenda']);
        $this->book($tenant, 'Antiga', -10);
        $id = Appointment::withoutGlobalScope('tenant')->firstOrFail()->id;

        $this->assertSame(['filtrado', ['Antiga']], $this->names('/painel/agendamentos?abrir='.$id, $tenant));
    }
}
