<?php

namespace Tests\Feature;

use App\Enums\ErrorSource;
use App\Enums\UserRole;
use App\Models\ErrorReport;
use App\Models\Partner;
use App\Models\User;
use App\Services\ErrorReportService;
use App\Support\ErrorScrubber;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PDOException;
use RuntimeException;
use Tests\TenantTestCase;

class ErrorMonitoringTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/teste/erro', function () {
            throw new RuntimeException('Falha ao avisar juliana@exemplo.com no (67) 99999-0001');
        });
    }

    protected function sameFailure(): RuntimeException
    {
        return new RuntimeException('Algo quebrou');
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function browserError(array $overrides = []): array
    {
        return array_merge([
            'name' => 'TypeError',
            'message' => "Cannot read properties of null (reading 'name')",
            'file' => 'http://localhost/build/assets/app-abc.js?v=1',
            'line' => 12,
            'stack' => "TypeError: x\n    at setup (http://localhost/build/assets/app-abc.js:12:34)",
            'url' => 'http://localhost/login',
        ], $overrides);
    }

    public function test_the_same_exception_three_times_is_one_group_counted_three_times(): void
    {
        report($this->sameFailure());
        report($this->sameFailure());
        report($this->sameFailure());

        $this->assertSame(1, ErrorReport::count());

        $report = ErrorReport::first();
        $this->assertSame(3, $report->occurrences);
        $this->assertSame(ErrorSource::Servidor, $report->source);
        $this->assertSame(RuntimeException::class, $report->exception_class);
        $this->assertSame('tests/Feature/ErrorMonitoringTest.php', $report->file);
        $this->assertNotNull($report->first_seen_at);
        $this->assertTrue($report->last_seen_at->gte($report->first_seen_at));
    }

    public function test_different_places_are_different_groups(): void
    {
        report(new RuntimeException('a'));
        report(new RuntimeException('b'));

        $this->assertSame(2, ErrorReport::count());
    }

    public function test_sql_values_are_removed_from_query_exceptions(): void
    {
        report(new QueryException(
            'mysql',
            'insert into customers (name, phone, email) values (?, ?, ?)',
            ['Juliana Alves', '67999990001', 'juliana@exemplo.com'],
            new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'Juliana Alves' for key 'customers_tenant_id_phone_unique'")
        ));

        $report = ErrorReport::firstOrFail();
        $stored = $report->message.' '.$report->trace;

        $this->assertStringContainsString('SQL: [removido]', $report->message);
        $this->assertStringNotContainsString('Juliana', $stored);
        $this->assertStringNotContainsString('67999990001', $stored);
        $this->assertStringNotContainsString('juliana@exemplo.com', $stored);
        $this->assertStringNotContainsString('insert into', $stored);
    }

    public function test_query_exception_is_grouped_by_the_application_line_not_the_vendor_one(): void
    {
        $this->expectsDatabaseQueryFailure();

        $report = ErrorReport::firstOrFail();

        $this->assertSame('tests/Feature/ErrorMonitoringTest.php', $report->file);
    }

    public function test_an_error_only_in_the_framework_keeps_the_framework_location(): void
    {
        $e = new RuntimeException('só do framework');
        $trace = new \ReflectionProperty(\Exception::class, 'trace');
        $trace->setValue($e, [
            ['file' => base_path('vendor/laravel/framework/src/Illuminate/Foundation/Http/Kernel.php'), 'line' => 10, 'function' => 'handle'],
            ['file' => base_path('public/index.php'), 'line' => 20, 'function' => 'handleRequest'],
        ]);
        $file = new \ReflectionProperty(\Exception::class, 'file');
        $file->setValue($e, base_path('vendor/laravel/framework/src/Illuminate/Routing/Router.php'));

        $this->assertSame('vendor/laravel/framework/src/Illuminate/Routing/Router.php', ErrorScrubber::location($e)['file']);
    }

    protected function expectsDatabaseQueryFailure(): void
    {
        try {
            DB::table('tabela_que_nao_existe')->where('phone', '67999990001')->first();
        } catch (QueryException $e) {
            report($e);
        }
    }

    public function test_request_errors_keep_the_url_without_query_and_mask_contacts(): void
    {
        $this->get('http://localhost/teste/erro?telefone=67999990001&nome=Juliana')->assertStatus(500);

        $report = ErrorReport::firstOrFail();

        $this->assertSame('http://localhost/teste/erro', $report->url);
        $this->assertSame('GET', $report->method);
        $this->assertSame('Falha ao avisar [e-mail] no [telefone]', $report->message);
        $this->assertStringNotContainsString('juliana', $report->trace);
        $this->assertStringNotContainsString('99999', $report->trace);
    }

    public function test_request_errors_keep_the_tenant_the_user_and_the_role(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/teste/erro'))->assertStatus(500);

        $report = ErrorReport::firstOrFail();

        $this->assertSame('barbearia', $report->tenant_slug);
        $this->assertSame($owner->id, $report->user_id);
        $this->assertSame(UserRole::Cliente, $report->user_role);
    }

    public function test_a_failing_write_never_breaks_the_request_or_the_report(): void
    {
        Schema::drop('error_reports');

        $this->get('http://localhost/teste/erro')->assertStatus(500);

        report(new RuntimeException('sem tabela'));

        $this->assertNull(app(ErrorReportService::class)->recordException(new RuntimeException('de novo')));
    }

    public function test_a_lost_database_connection_is_not_recorded(): void
    {
        $lost = new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] Connection refused'));

        $this->assertNull(app(ErrorReportService::class)->recordException($lost));
        $this->assertSame(0, ErrorReport::count());
    }

    public function test_the_browser_endpoint_works_without_login_on_both_domains(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);

        $this->postJson('http://localhost/erros-do-navegador', $this->browserError())->assertNoContent();
        $this->postJson($this->tenantUrl($tenant, '/erros-do-navegador'), $this->browserError([
            'line' => 99,
            'tenant_slug' => 'outro-negocio',
        ]))->assertNoContent();

        $central = ErrorReport::where('line', 12)->firstOrFail();
        $public = ErrorReport::where('line', 99)->firstOrFail();

        $this->assertSame(ErrorSource::Navegador, $central->source);
        $this->assertNull($central->tenant_slug);
        $this->assertSame('http://localhost/build/assets/app-abc.js', $central->file);
        $this->assertSame('barbearia', $public->tenant_slug);
        $this->assertNull($public->user_id);
    }

    public function test_the_browser_endpoint_groups_repeated_errors(): void
    {
        $this->postJson('http://localhost/erros-do-navegador', $this->browserError());
        $this->postJson('http://localhost/erros-do-navegador', $this->browserError());

        $this->assertSame(1, ErrorReport::count());
        $this->assertSame(2, ErrorReport::first()->occurrences);
    }

    public function test_the_browser_endpoint_scrubs_contacts_and_queries(): void
    {
        $this->postJson('http://localhost/erros-do-navegador', $this->browserError([
            'message' => 'Falha para juliana@exemplo.com no 67999990001',
            'stack' => "Error: juliana@exemplo.com\n    at x (http://localhost/app.js:1:2)",
            'url' => 'http://localhost/agendar?nome=Juliana&telefone=67999990001',
        ]))->assertNoContent();

        $report = ErrorReport::firstOrFail();

        $this->assertSame('Falha para [e-mail] no [telefone]', $report->message);
        $this->assertSame('http://localhost/agendar', $report->url);
        $this->assertStringNotContainsString('juliana', $report->trace);
    }

    public function test_a_browser_error_keeps_the_device_the_screen_and_whether_the_page_was_translated(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'])
            ->postJson('http://localhost/erros-do-navegador', $this->browserError(['viewport' => '390x844', 'translated' => true]))
            ->assertNoContent();

        $report = ErrorReport::query()->firstOrFail();

        $this->assertSame('390x844', $report->viewport);
        $this->assertTrue($report->translated);
        $this->assertStringContainsString('iPhone', $report->device);
        $this->assertStringContainsString('iPhone OS 18_0', $report->user_agent);

        $this->postJson('http://localhost/erros-do-navegador', $this->browserError(['line' => 99, 'viewport' => '../etc']))
            ->assertStatus(422);
    }

    public function test_the_browser_endpoint_is_throttled_by_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('http://localhost/erros-do-navegador', $this->browserError(['line' => $i]))->assertNoContent();
        }

        $this->postJson('http://localhost/erros-do-navegador', $this->browserError(['line' => 50]))->assertStatus(429);
        $this->assertSame(10, ErrorReport::count());

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('http://localhost/erros-do-navegador', $this->browserError(['line' => 51]))
            ->assertNoContent();
    }

    public function test_the_browser_endpoint_validates_the_payload(): void
    {
        $this->postJson('http://localhost/erros-do-navegador', ['message' => str_repeat('a', 5000)])
            ->assertUnprocessable();

        $this->assertSame(0, ErrorReport::count());
    }

    public function test_only_the_admin_sees_the_health_screen(): void
    {
        report($this->sameFailure());

        $this->actingAs($this->admin())
            ->get('http://localhost/admin/saude')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Health/Index')
                ->has('day', 1)
                ->has('week', 1)
                ->where('day.0.occurrences', 1));
    }

    public function test_the_seller_and_the_business_owner_get_403(): void
    {
        $report = app(ErrorReportService::class)->recordException($this->sameFailure());
        $partner = Partner::create(['name' => 'Parceiro', 'slug' => 'parceiro', 'active' => true]);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'partner_id' => $partner->id, 'active' => true]);
        $owner = $this->makeOwner($this->makeTenant());

        foreach ([$seller, $owner] as $user) {
            $this->actingAs($user)->get('http://localhost/admin/saude')->assertForbidden();
            $this->actingAs($user)->get("http://localhost/admin/saude/{$report->id}")->assertForbidden();
            $this->actingAs($user)->post("http://localhost/admin/saude/{$report->id}/resolver")->assertForbidden();
        }

        $this->assertNull($report->fresh()->resolved_at);
    }

    public function test_the_detail_shows_the_stack(): void
    {
        $report = app(ErrorReportService::class)->recordException($this->sameFailure());

        $this->actingAs($this->admin())
            ->get("http://localhost/admin/saude/{$report->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Health/Show')
                ->where('report.id', $report->id)
                ->where('report.trace', fn ($trace) => str_contains($trace, 'ErrorMonitoringTest')));
    }

    public function test_a_resolved_group_reopens_when_it_happens_again(): void
    {
        $service = app(ErrorReportService::class);
        $report = $service->recordException($this->sameFailure());

        $this->actingAs($this->admin())
            ->post("http://localhost/admin/saude/{$report->id}/resolver")
            ->assertRedirect();

        $this->assertNotNull($report->fresh()->resolved_at);

        $this->travel(1)->hours();
        $service->recordException($this->sameFailure());

        $report->refresh();
        $this->assertNull($report->resolved_at);
        $this->assertNotNull($report->reopened_at);
        $this->assertSame(2, $report->occurrences);
        $this->assertSame(1, ErrorReport::count());
    }

    public function test_the_new_errors_command_does_not_repeat_what_it_already_announced(): void
    {
        $service = app(ErrorReportService::class);
        $report = $service->recordException($this->sameFailure());

        $this->artisan('marcai:saude --novos')
            ->expectsOutputToContain('1 erro novo no Marcaí')
            ->expectsOutputToContain('RuntimeException')
            ->assertSuccessful();

        $service->recordException($this->sameFailure());

        $this->artisan('marcai:saude --novos')
            ->doesntExpectOutputToContain('RuntimeException')
            ->assertSuccessful();

        $service->resolve($report->fresh());
        $service->recordException($this->sameFailure());

        $this->artisan('marcai:saude --novos')
            ->expectsOutputToContain('RuntimeException (reaberto)')
            ->assertSuccessful();
    }

    public function test_the_new_errors_summary_never_carries_the_message(): void
    {
        report(new RuntimeException('Cliente Juliana Alves não encontrada'));

        $this->artisan('marcai:saude --novos')
            ->doesntExpectOutputToContain('Juliana')
            ->expectsOutputToContain('/admin/saude')
            ->assertSuccessful();
    }

    public function test_retention_removes_resolved_and_stale_groups(): void
    {
        $service = app(ErrorReportService::class);

        $this->travel(-40)->days();
        $stale = $service->recordException(new RuntimeException('parado'));
        $resolved = $service->recordException(new RuntimeException('resolvido'));
        $service->resolve($resolved);
        $this->travelBack();

        $recent = $service->recordException(new RuntimeException('recente'));

        $this->artisan('marcai:saude --limpar')
            ->expectsOutput('Grupos de erro apagados: 2')
            ->assertSuccessful();

        $this->assertNull(ErrorReport::find($stale->id));
        $this->assertNull(ErrorReport::find($resolved->id));
        $this->assertNotNull(ErrorReport::find($recent->id));
    }

    public function test_failed_jobs_are_listed_without_their_payload(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Listeners\\SendAppointmentPush', 'data' => ['customer_name' => 'Juliana Alves']]),
            'exception' => "RuntimeException: Falha para juliana@exemplo.com\n#0 app/X.php(1)",
            'failed_at' => now(),
        ]);

        $this->actingAs($this->admin())
            ->get('http://localhost/admin/saude')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('failedJobsCount', 1)
                ->where('failedJobs.0.name', 'SendAppointmentPush')
                ->where('failedJobs.0.error', 'RuntimeException: Falha para [e-mail]')
                ->missing('failedJobs.0.payload'));
    }

    public function test_the_retention_runs_in_the_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('marcai:saude --limpar')
            ->assertSuccessful();
    }
}
