<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class VacationAccessTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function barbershop(): array
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos', 'active' => true]);
        $rodrigo = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rodrigo', 'active' => true]);

        return [$tenant, $marcos, $rodrigo];
    }

    protected function staff(Tenant $tenant, Professional $professional, string $email): User
    {
        return User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => UserRole::Funcionario,
            'professional_id' => $professional->id,
            'email' => $email,
            'password' => 'password',
            'active' => true,
        ]);
    }

    protected function vacation(Tenant $tenant, Professional $professional, array $extra = []): \Illuminate\Testing\TestResponse
    {
        $today = CarbonImmutable::now($tenant->timezone);

        return $this->actingAs($this->makeOwner($tenant))->post($this->tenantUrl($tenant, '/painel/bloqueios'), array_merge([
            'reason' => 'Férias',
            'starts_on' => $today->subDay()->toDateString(),
            'ends_on' => $today->addDays(5)->toDateString(),
            'all_day' => true,
            'professional_id' => $professional->id,
            'pauses_access' => true,
        ], $extra));
    }

    public function test_the_staff_member_on_vacation_loses_access_until_the_last_day(): void
    {
        [$tenant, $marcos, $rodrigo] = $this->barbershop();
        $onVacation = $this->staff($tenant, $marcos, 'marcos@teste.local');
        $working = $this->staff($tenant, $rodrigo, 'rodrigo@teste.local');

        $this->vacation($tenant, $marcos)->assertSessionHasNoErrors();
        $this->assertTrue(ScheduleBlock::withoutGlobalScopes()->firstOrFail()->pauses_access);
        auth()->logout();

        $this->actingAs($onVacation)
            ->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->post($this->tenantUrl($tenant, '/login'), ['login' => 'marcos@teste.local', 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertStringContainsString('pausado durante as férias', session('errors')->first('login'));
        $this->assertGuest();

        $this->actingAs($working)->get($this->tenantUrl($tenant, '/painel/dashboard'))->assertOk();
        auth()->logout();

        $this->travel(7)->days();

        $this->post($this->tenantUrl($tenant, '/login'), ['login' => 'marcos@teste.local', 'password' => 'password'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($onVacation);
    }

    public function test_the_team_list_shows_the_pause(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $this->staff($tenant, $marcos, 'marcos@teste.local');
        $this->vacation($tenant, $marcos);

        $this->actingAs($this->makeOwner($tenant, ['email' => 'outro@teste.local']))
            ->get($this->tenantUrl($tenant, '/painel/equipe'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('members.0.paused', fn ($label) => str_starts_with($label, 'Acesso pausado até ')));
    }

    public function test_pausing_access_needs_a_professional_and_the_whole_day(): void
    {
        [$tenant, $marcos] = $this->barbershop();

        $this->vacation($tenant, $marcos, ['professional_id' => null])->assertSessionHasErrors('pauses_access');
        $this->vacation($tenant, $marcos, ['all_day' => false, 'starts_at' => '15:00', 'ends_at' => '18:00'])->assertSessionHasErrors('pauses_access');
        $this->assertSame(0, ScheduleBlock::withoutGlobalScopes()->count());
    }

    public function test_a_plain_vacation_keeps_the_access(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $member = $this->staff($tenant, $marcos, 'marcos@teste.local');
        $this->vacation($tenant, $marcos, ['pauses_access' => false]);
        auth()->logout();

        $this->actingAs($member)->get($this->tenantUrl($tenant, '/painel/dashboard'))->assertOk();
    }
}
