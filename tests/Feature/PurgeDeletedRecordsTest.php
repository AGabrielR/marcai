<?php

namespace Tests\Feature;

use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PurgeDeletedRecordsTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function trashedService(string $name, int $daysAgo): Service
    {
        $service = $this->makeService($this->makeTenant(['slug' => 'c'.uniqid()]), 1, ['name' => $name]);
        $service->delete();
        $service->forceFill(['deleted_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $service;
    }

    public function test_it_eliminates_what_passed_the_grace_period(): void
    {
        $old = $this->trashedService('Antigo', 120);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseMissing('services', ['id' => $old->id]);
    }

    public function test_it_keeps_what_is_still_inside_the_grace_period(): void
    {
        $recent = $this->trashedService('Recente', 10);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseHas('services', ['id' => $recent->id]);
    }

    public function test_it_never_touches_a_live_record(): void
    {
        $tenant = $this->makeTenant();
        $live = $this->makeService($tenant, 1, ['name' => 'Ativo']);
        $this->trashedService('Antigo', 200);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseHas('services', ['id' => $live->id, 'deleted_at' => null]);
    }

    public function test_simulating_deletes_nothing(): void
    {
        $old = $this->trashedService('Antigo', 200);

        $this->artisan('marcai:purgar', ['--simular' => true])->assertSuccessful();

        $this->assertDatabaseHas('services', ['id' => $old->id]);
    }

    public function test_the_grace_period_is_configurable(): void
    {
        $service = $this->trashedService('Trinta dias', 30);

        $this->artisan('marcai:purgar', ['--dias' => 200])->assertSuccessful();
        $this->assertDatabaseHas('services', ['id' => $service->id]);

        $this->artisan('marcai:purgar', ['--dias' => 15])->assertSuccessful();
        $this->assertDatabaseMissing('services', ['id' => $service->id]);
    }
}
