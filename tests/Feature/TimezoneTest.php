<?php

namespace Tests\Feature;

use App\Enums\AccessEvent;
use App\Enums\UserRole;
use App\Models\AccessLog;
use App\Models\Appointment;
use App\Models\User;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class TimezoneTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_a_business_in_another_timezone_does_not_change_how_timestamps_are_stored(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00:00', 'UTC'));
        $tenant = $this->makeTenant(['timezone' => 'America/Manaus']);
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();

        $this->assertSame('America/Sao_Paulo', date_default_timezone_get());
        $this->assertSame('09:00', Appointment::withoutGlobalScope('tenant')->firstOrFail()->created_at->format('H:i'));
    }

    public function test_today_for_a_booking_is_the_business_day_not_the_server_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-02 03:30:00', 'UTC'));
        $tenant = $this->makeTenant(['timezone' => 'America/Manaus', 'min_notice_minutes' => 0]);
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => '2026-10-01',
            'start_time' => '23:30',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertSessionDoesntHaveErrors('scheduled_date');
    }

    public function test_date_and_time_are_shown_in_the_browser_timezone(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true, 'email' => 'admin@agenda.local']);
        AccessLog::create(['event' => AccessEvent::Entrada, 'user_id' => $admin->id, 'ip' => '1.1.1.1'])
            ->forceFill(['created_at' => CarbonImmutable::parse('2026-10-01 08:37:12', 'America/Sao_Paulo')])
            ->save();

        $this->actingAs($admin)->get('http://localhost/admin/acessos?aba=registro&periodo=tudo')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('logs.data.0.at', '01/10/2026 08:37:12'));

        $this->actingAs($admin)->withUnencryptedCookie('marcai_tz', 'America/Campo_Grande')
            ->get('http://localhost/admin/acessos?aba=registro&periodo=tudo')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('logs.data.0.at', '01/10/2026 07:37:12'));

        $this->withUnencryptedCookie('marcai_tz', 'Lua/Base')
            ->get('http://localhost/admin/acessos?aba=registro&periodo=tudo');
        $this->assertSame('01/10/2026 08:37:12', BrazilianDate::dateTime(CarbonImmutable::parse('2026-10-01 08:37:12', 'America/Sao_Paulo')));
    }
}
