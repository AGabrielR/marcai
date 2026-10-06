<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use App\Services\PlatformDigestService;
use App\Support\LoginThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

class SecurityLimitsTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function attempt(string $login, string $password = 'errada', string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->from('http://localhost/login')
            ->post('http://localhost/login', ['login' => $login, 'password' => $password]);
    }

    protected function booking($tenant, $service, array $overrides = [], string $ip = '10.0.0.2')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->from($this->tenantUrl($tenant, '/'))
            ->post($this->tenantUrl($tenant, '/agendar'), array_merge([
                'service_id' => $service->id,
                'scheduled_date' => $this->nextWeekday(),
                'start_time' => '10:00',
                'customer_name' => 'Fulano da Silva',
                'customer_phone' => '(11) 99999-0000',
            ], $overrides));
    }

    public function test_the_fifth_wrong_password_locks_the_login_even_with_the_right_one(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@agenda.local']);

        foreach (range(1, 4) as $try) {
            $this->attempt($admin->email)->assertSessionHasErrors(['login' => 'Estas credenciais não conferem com nossos registros.']);
        }

        $this->attempt($admin->email)->assertSessionHasErrors(['login' => 'Muitas tentativas. Tente de novo em 60 segundos.']);
        $this->attempt($admin->email, 'password')->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_the_lock_grows_each_time_and_ends_on_its_own(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@agenda.local']);

        foreach (range(1, 5) as $try) {
            $this->attempt($admin->email);
        }

        $this->travel(61)->seconds();

        foreach (range(1, 5) as $try) {
            $this->attempt($admin->email);
        }

        $this->attempt($admin->email, 'password')->assertSessionHasErrors(['login' => 'Muitas tentativas. Tente de novo em 2 minutos.']);

        $this->travel(121)->seconds();

        $this->attempt($admin->email, 'password')->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_right_password_clears_the_wrong_attempts(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@agenda.local']);

        foreach (range(1, 4) as $try) {
            $this->attempt($admin->email);
        }

        $this->attempt($admin->email, 'password')->assertRedirect();
        $this->post('http://localhost/logout');

        foreach (range(1, 4) as $try) {
            $this->attempt($admin->email)->assertSessionHasErrors(['login' => 'Estas credenciais não conferem com nossos registros.']);
        }
    }

    public function test_the_lock_is_per_address_so_the_owner_still_gets_in_from_elsewhere(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@agenda.local']);

        foreach (range(1, 5) as $try) {
            $this->attempt($admin->email, ip: '10.9.9.9');
        }

        $this->attempt($admin->email, 'password', '10.0.0.1')->assertRedirect(route('admin.dashboard'));
    }

    public function test_one_address_trying_many_logins_is_stopped(): void
    {
        foreach (range(1, LoginThrottle::MAX_PER_IP) as $index) {
            $this->attempt("pessoa{$index}@exemplo.com");
        }

        $this->attempt('outra@exemplo.com')->assertSessionHasErrors(['login' => 'Muitas tentativas. Tente de novo em 10 minutos.']);
    }

    public function test_a_lockout_reaches_the_telegram_alerts_once_with_the_login_masked(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@agenda.local']);
        $this->makeTenant();
        app(PlatformDigestService::class)->alerts();

        foreach (range(1, 5) as $try) {
            $this->attempt($admin->email, ip: '200.1.2.3');
        }

        $alerts = app(PlatformDigestService::class)->alerts();

        $this->assertCount(1, $alerts);
        $this->assertSame('Login bloqueado por senha errada: ad***@agenda.local (endereço 200.1.2.3), 1ª vez nas últimas 24 horas. Bloqueado por 1 min.', $alerts[0]);
        $this->assertSame([], app(PlatformDigestService::class)->alerts());
    }

    public function test_a_phone_login_is_masked_to_the_last_digits(): void
    {
        $this->assertSame('***0001', LoginThrottle::mask('67999990001'));
        $this->assertSame('jo***@exemplo.com', LoginThrottle::mask('joana@exemplo.com'));
    }

    public function test_the_hidden_field_filled_by_a_robot_is_refused(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->booking($tenant, $service, ['website' => 'https://spam.example'])->assertSessionHasErrors('website');

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_the_same_phone_cannot_book_over_and_over(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        foreach (['10:00', '10:30', '11:00', '11:30', '12:00'] as $index => $time) {
            $this->booking($tenant, $service, ['start_time' => $time], "10.0.1.{$index}")->assertSessionHasNoErrors();
        }

        $this->booking($tenant, $service, ['start_time' => '13:00'], '10.0.1.9')
            ->assertSessionHasErrors(['start_time' => 'Muitos agendamentos seguidos daqui. Espere alguns minutos e tente de novo.']);

        $this->assertSame(5, Appointment::withoutGlobalScope('tenant')->count());
    }

    public function test_one_address_cannot_flood_the_agenda_with_different_phones(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        foreach (range(1, 8) as $index) {
            $this->booking($tenant, $service, ['start_time' => '14:00', 'customer_phone' => "(11) 98888-000{$index}"]);
        }

        $this->booking($tenant, $service, ['start_time' => '15:00', 'customer_phone' => '(11) 97777-0000'])
            ->assertSessionHasErrors(['start_time' => 'Muitos agendamentos seguidos daqui. Espere alguns minutos e tente de novo.']);
    }

    public function test_no_route_uses_a_numeric_throttle(): void
    {
        $numeric = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => collect($route->gatherMiddleware())->contains(fn ($middleware) => is_string($middleware) && preg_match('/^throttle:\d/', $middleware)))
            ->map(fn ($route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $numeric);
    }

    public function test_browsing_one_public_route_does_not_use_up_another(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $this->booking($tenant, $service)->assertSessionHasNoErrors();
        $code = Appointment::withoutGlobalScope('tenant')->value('code');

        foreach (range(1, 70) as $ignored) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
                ->get($this->tenantUrl($tenant, '/disponibilidade?service_id='.$service->id.'&date='.$this->nextWeekday()));
        }

        foreach (range(1, 20) as $ignored) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
                ->post($this->tenantUrl($tenant, '/este-aparelho/esquecer'));

            $this->assertNotSame(429, $response->status());
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->post($this->tenantUrl($tenant, '/este-aparelho/esquecer'))
            ->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->get($this->tenantUrl($tenant, '/agendamento/'.$code))
            ->assertOk();
    }

    public function test_an_svg_logo_is_refused(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($owner)
            ->from($this->tenantUrl($tenant, '/painel/configuracoes'))
            ->post($this->tenantUrl($tenant, '/painel/configuracoes/aparencia'), [
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'logo' => $svg,
            ])
            ->assertSessionHasErrors('logo');

        $this->assertNull($tenant->fresh()->logo_path);
    }
}
