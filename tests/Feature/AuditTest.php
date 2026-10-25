<?php

namespace Tests\Feature;

use App\Enums\AuditActor;
use App\Enums\AuditEvent;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AuditTest extends TenantTestCase
{
    use RefreshDatabase, WithConsoleEvents;

    public function test_an_owner_change_is_recorded_with_who_when_and_before_and_after(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant, ['name' => 'Zé Dono']);
        $service = $this->makeService($tenant, attributes: ['name' => 'Corte', 'active' => true]);

        $this->actingAs($owner)->patch($this->tenantUrl($tenant, "/painel/servicos/{$service->id}/toggle"))->assertRedirect();

        $log = AuditLog::where('auditable_type', 'Service')->where('event', AuditEvent::Alterou)->latest('id')->firstOrFail();

        $this->assertSame($tenant->id, $log->tenant_id);
        $this->assertSame(AuditActor::Pessoa, $log->actor_type);
        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame('Zé Dono', $log->actor_name);
        $this->assertSame('panel.services.toggle', $log->source);
        $this->assertSame('Corte', $log->auditable_label);
        $this->assertSame([['field' => 'active', 'old' => 'Sim', 'new' => 'Não']], $log->changes);
        $this->assertNotNull($log->ip);

        $this->actingAs($owner)->delete($this->tenantUrl($tenant, "/painel/servicos/{$service->id}"))->assertRedirect();
        $this->assertTrue(AuditLog::where('auditable_type', 'Service')->where('event', AuditEvent::Removeu)->exists());
    }

    public function test_a_public_booking_is_recorded_as_the_site_without_the_personal_data_typed(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulana Secreta',
            'customer_phone' => '(11) 98888-7777',
        ])->assertRedirect();

        $logs = AuditLog::whereIn('auditable_type', ['Appointment', 'Customer'])->get();

        $this->assertCount(2, $logs->where('event', AuditEvent::Criou));
        $this->assertTrue($logs->every(fn (AuditLog $log) => $log->actor_type === AuditActor::Site && $log->actor_id === null));
        $this->assertStringNotContainsString('Fulana', json_encode($logs->pluck('changes')->all(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('98888', json_encode($logs->pluck('changes')->all()));
        $this->assertStringNotContainsString('Fulana', (string) $logs->firstWhere('auditable_type', 'Customer')->auditable_label);
    }

    public function test_support_inside_the_panel_is_recorded_as_support(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $admin = User::factory()->admin()->create(['name' => 'Antonio Suporte']);
        $service = $this->makeService($tenant);

        $this->actingAs($owner)
            ->withSession(['impersonator' => ['id' => $admin->id, 'name' => $admin->name]])
            ->patch($this->tenantUrl($tenant, "/painel/servicos/{$service->id}/toggle"))
            ->assertRedirect();

        $log = AuditLog::where('auditable_type', 'Service')->latest('id')->firstOrFail();
        $this->assertSame(AuditActor::Suporte, $log->actor_type);
        $this->assertSame($admin->id, $log->actor_id);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/historico'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('entries.data.0.actor', 'Suporte do Marcaí'));

        app(\App\Support\TenantContext::class)->set(null);

        $this->actingAs($admin)->get('http://localhost/admin/acessos?aba=alteracoes&recurso=Service')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('audit.data.0.actor', 'Suporte do Marcaí (Antonio Suporte)')
                ->where('audit.data.0.tenant', $tenant->name));
    }

    public function test_the_admin_list_hides_prospect_demo_pages_unless_asked(): void
    {
        $real = $this->makeTenant(['slug' => 'cliente-real', 'name' => 'Cliente Real']);
        $demo = $this->makeTenant(['slug' => 'vitrine-prospeccao', 'name' => 'Vitrine Prospeccao', 'is_demo' => true]);
        $demo->forceFill(['demo_expires_on' => now()->addDays(10)->toDateString()])->save();
        $this->makeService($real, attributes: ['name' => 'Corte real']);
        $this->makeService($demo, attributes: ['name' => 'Corte demo']);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
        app(\App\Support\TenantContext::class)->set(null);

        $records = fn (string $query) => collect($this->actingAs($admin)->get('http://localhost/admin/acessos?aba=alteracoes&recurso=Service'.$query)->viewData('page')['props']['audit']['data'])->pluck('record')->all();

        $this->assertSame(['Corte real'], $records(''));
        $this->assertSame(['Corte demo'], $records('&escopo=demos'));
        $this->assertEqualsCanonicalizing(['Corte real', 'Corte demo'], $records('&escopo=tudo'));
        $this->assertSame(['Corte demo'], $records('&negocio='.$demo->id));

        $real->forceFill(['active' => false])->save();
        $this->assertSame([], $records('&situacao=ativos'));
        $this->assertSame(['Corte real'], $records('&situacao=inativos'));
        $this->assertSame(['Corte real'], $records(''));
    }

    public function test_scheduled_commands_are_recorded_as_automatic_with_the_task_name(): void
    {
        $tenant = $this->makeTenant(['is_demo' => true, 'active' => true]);
        $tenant->forceFill(['demo_expires_on' => now()->subDays(2)->toDateString()])->save();

        $this->artisan('marcai:demos-vencidas')->assertSuccessful();

        $log = AuditLog::where('auditable_type', 'Tenant')->where('event', AuditEvent::Alterou)->latest('id')->firstOrFail();
        $this->assertSame(AuditActor::Automatico, $log->actor_type);
        $this->assertSame('marcai:demos-vencidas', $log->source);

        $this->actingAs(User::factory()->admin()->create())->get('http://localhost/admin/acessos?aba=alteracoes&escopo=tudo&recurso=Tenant&acao=2&origem='.AuditActor::Automatico->value)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('audit.data.0.actor', 'Automático')
                ->where('audit.data.0.source', 'páginas de demonstração vencidas'));
    }

    public function test_passwords_are_hidden_and_background_noise_is_not_recorded(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $before = AuditLog::count();

        $owner->forceFill(['last_seen_at' => now()])->save();
        $this->assertSame($before, AuditLog::count());

        $owner->forceFill(['password' => Hash::make('outra-senha-forte')])->save();

        $log = AuditLog::latest('id')->firstOrFail();
        $this->assertSame([['field' => 'password', 'old' => null, 'new' => '(oculto)', 'masked' => true]], $log->changes);
    }

    public function test_the_owner_sees_only_their_business_and_never_the_billing_with_the_marcai(): void
    {
        $tenant = $this->makeTenant();
        $other = $this->makeTenant(['slug' => 'outro']);
        $owner = $this->makeOwner($tenant);
        $this->makeService($tenant, attributes: ['name' => 'Meu serviço']);
        $this->makeService($other, attributes: ['name' => 'Serviço do outro']);
        AuditLog::create(['tenant_id' => $tenant->id, 'auditable_type' => 'Subscription', 'auditable_id' => 1, 'auditable_label' => '#1', 'event' => AuditEvent::Alterou, 'actor_type' => AuditActor::Pessoa, 'changes' => [['field' => 'price', 'old' => '59', 'new' => '49']]]);

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/historico?periodo=tudo'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Audit/Index')
                ->where('entries.data', fn ($entries) => collect($entries)->pluck('record')->contains('Meu serviço')
                    && ! collect($entries)->pluck('record')->contains('Serviço do outro')
                    && ! collect($entries)->pluck('type')->contains('Assinatura')
                    && collect($entries)->every(fn (array $entry) => $entry['ip'] === null)));

        $staff = User::factory()->staffOf($tenant)->create();
        $this->actingAs($staff)->get($this->tenantUrl($tenant, '/painel/historico'))->assertForbidden();
    }

    public function test_business_hours_are_labelled_by_weekday(): void
    {
        $this->makeTenant();

        $this->assertSame('Domingo 09:00–18:00', AuditLog::where('auditable_type', 'BusinessHour')->orderBy('id')->value('auditable_label'));
    }

    public function test_entries_older_than_the_retention_are_deleted(): void
    {
        $tenant = $this->makeTenant();
        $this->makeService($tenant);
        AuditLog::query()->update(['created_at' => now()->subMonths(13)]);
        $this->makeService($tenant, attributes: ['name' => 'Recente']);

        $this->artisan('marcai:saude --limpar')->assertSuccessful();

        $this->assertSame(['Recente'], AuditLog::where('auditable_type', 'Service')->pluck('auditable_label')->all());
    }

    public function test_a_seller_cannot_open_the_change_history(): void
    {
        $seller = User::factory()->create(['role' => UserRole::Vendedor]);

        $this->actingAs($seller)->get('http://localhost/admin/acessos?aba=alteracoes')->assertForbidden();
    }
}
