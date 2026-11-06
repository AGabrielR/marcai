<?php

namespace Tests\Feature;

use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\AssistantMessage;
use App\Models\AuditLog;
use App\Models\BusinessHour;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AssistantTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $owner;

    protected array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.anthropic.key' => 'test-key']);
        $this->tenant = $this->makeTenant(['slot_interval_minutes' => 30]);
        $this->owner = $this->makeOwner($this->tenant);
    }

    protected function url(string $path): string
    {
        return $this->tenantUrl($this->tenant, $path);
    }

    protected function fakeReply(array $json, bool $fail = false): void
    {
        $mock = \Mockery::mock(AssistantService::class, [app(\App\Services\Assistant\AssistantActions::class)])->makePartial();
        $this->app->instance(AssistantService::class, $mock);
        $mock->shouldAllowMockingProtectedMethods()
                ->shouldReceive('request')
                ->andReturnUsing(function (string $model, string $system, array $messages) use ($json, $fail) {
                    $this->calls[] = compact('model', 'system', 'messages');

                    if ($fail) {
                        throw new \RuntimeException('fora do ar');
                    }

                    return ['json' => $json, 'stop_reason' => 'end_turn', 'input_tokens' => 10, 'output_tokens' => 10];
                });
    }

    protected function proposal(array $action): AssistantMessage
    {
        return AssistantMessage::create([
            'tenant_id' => $this->tenant->id,
            'role' => 'assistant',
            'content' => 'Confira.',
            'actions' => [$action + ['status' => 'pending', 'result' => null]],
        ]);
    }

    protected function applyAction(AssistantMessage $message, array $data, int $index = 0)
    {
        return $this->actingAs($this->owner)->post($this->url("/painel/assistente/mensagens/{$message->id}/acoes/{$index}"), ['data' => $data]);
    }

    public function test_the_page_opens_with_the_guide_and_the_daily_limit(): void
    {
        $this->actingAs($this->owner)->get($this->url('/painel/assistente'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Assistant')
                ->where('enabled', true)
                ->where('remaining', AssistantService::DAILY_LIMIT)
                ->where('guide.0.key', 'services')
                ->where('guide.0.done', false)
                ->has('guide', 7)
                ->has('messages', 0));
    }

    public function test_a_message_becomes_a_reply_with_clean_proposals(): void
    {
        $this->fakeReply([
            'messages' => ['Achei 2 serviços.', 'Confere aí embaixo?'],
            'actions' => [
                ['type' => 'services', 'items' => [
                    ['name' => 'Corte', 'description' => null, 'price' => 40, 'minutes' => 30],
                    ['name' => '', 'description' => null, 'price' => 10, 'minutes' => 10],
                    ['name' => 'Barba', 'description' => null, 'price' => -1, 'minutes' => 9999],
                ]],
                ['type' => 'hours', 'ranges' => [
                    ['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00'],
                    ['weekday' => 2, 'opens_at' => '18:00', 'closes_at' => '09:00'],
                ]],
                ['type' => 'apagar_tudo'],
            ],
            'suggestions' => ['Atendo também aos sábados'],
        ]);

        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['text' => 'Corte 40, barba 30. Seg 9 às 18'])->assertSessionHasNoErrors();

        $this->assertSame('claude-haiku-5-5', $this->calls[0]['model']);
        $this->assertStringContainsString('Corte 40, barba 30', $this->calls[0]['messages'][0]['content'][0]['text']);
        $this->assertSame(0, Service::query()->withoutGlobalScope('tenant')->count());

        $reply = AssistantMessage::query()->withoutGlobalScope('tenant')->where('role', 'assistant')->sole();
        $this->assertSame("Achei 2 serviços.\n\nConfere aí embaixo?", $reply->content);
        $this->assertCount(2, $reply->actions);
        $this->assertSame(['Corte', 'Barba'], array_column($reply->actions[0]['data']['items'], 'name'));
        $this->assertNull($reply->actions[0]['data']['items'][1]['price']);
        $this->assertNull($reply->actions[0]['data']['items'][1]['minutes']);
        $this->assertCount(1, $reply->actions[1]['data']['days']);
        $this->assertSame('pending', $reply->actions[0]['status']);
        $this->assertSame(AssistantService::DAILY_LIMIT - 1, app(AssistantService::class)->remaining($this->tenant));
    }

    public function test_the_history_goes_along_and_starts_with_the_owner(): void
    {
        AssistantMessage::create(['tenant_id' => $this->tenant->id, 'role' => 'assistant', 'content' => 'Sobra antiga.']);
        AssistantMessage::create(['tenant_id' => $this->tenant->id, 'role' => 'user', 'content' => 'Corte 40', 'attachment' => 'foto']);
        $this->proposal(['type' => 'contact', 'data' => ['phone' => '11999998888']]);
        $this->fakeReply(['messages' => ['Ok'], 'actions' => [], 'suggestions' => []]);

        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['text' => 'E agora?']);

        $messages = $this->calls[0]['messages'];
        $this->assertSame('user', $messages[0]['role']);
        $this->assertStringContainsString('anexou uma foto', $messages[0]['content']);
        $this->assertStringContainsString('contact (aguardando o dono)', $messages[1]['content']);
        $this->assertSame('user', end($messages)['role']);
    }

    public function test_a_photo_and_a_pdf_go_to_the_image_model(): void
    {
        $this->fakeReply(['messages' => ['Li a foto.'], 'actions' => [], 'suggestions' => []]);

        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['file' => UploadedFile::fake()->image('tabela.jpg', 3000, 2000)]);
        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['file' => UploadedFile::fake()->create('agenda.pdf', 50, 'application/pdf')]);

        $this->assertSame('claude-sonnet-5-5', $this->calls[0]['model']);
        $image = $this->calls[0]['messages'][0]['content'][0];
        $this->assertSame('image', $image['type']);
        [$width] = getimagesizefromstring(base64_decode($image['source']['data']));
        $this->assertSame(AssistantService::IMAGE_EDGE, $width);
        $this->assertSame('document', end($this->calls[1]['messages'])['content'][0]['type']);
        $this->assertSame(['foto', 'pdf'], AssistantMessage::query()->where('role', 'user')->orderBy('id')->pluck('attachment')->all());
    }

    public function test_a_failure_is_not_counted(): void
    {
        $this->fakeReply([], fail: true);

        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['text' => 'Oi'])->assertSessionHasErrors('text');

        $this->assertSame(0, AssistantMessage::query()->count());
        $this->assertSame(AssistantService::DAILY_LIMIT, app(AssistantService::class)->remaining($this->tenant));
    }

    public function test_the_daily_limit_is_enforced(): void
    {
        for ($i = 0; $i < AssistantService::DAILY_LIMIT; $i++) {
            AssistantMessage::create(['tenant_id' => $this->tenant->id, 'role' => 'user', 'content' => 'oi']);
        }

        $this->fakeReply(['messages' => ['Ok'], 'actions' => [], 'suggestions' => []]);

        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['text' => 'Mais uma'])->assertSessionHasErrors('text');
        $this->assertSame([], $this->calls);
    }

    public function test_confirming_services_creates_them_once(): void
    {
        $message = $this->proposal(['type' => 'services', 'data' => ['items' => [['name' => 'Corte', 'price' => 40, 'minutes' => 30]]]]);

        $this->applyAction($message, ['items' => [
            ['name' => 'Corte masculino', 'price' => 45, 'minutes' => 30],
            ['name' => 'Corte e barba', 'price' => null, 'minutes' => 50],
        ]])->assertSessionHasNoErrors();

        $services = Service::query()->withoutGlobalScope('tenant')->get()->keyBy('name');
        $this->assertSame(1, $services['Corte masculino']->slots);
        $this->assertSame(2, $services['Corte e barba']->slots);
        $this->assertSame('applied', $message->fresh()->actions[0]['status']);

        $this->applyAction($message, ['items' => [['name' => 'De novo']]])->assertSessionHasErrors('data');
        $this->assertSame(2, Service::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_confirming_hours_replaces_the_schedule(): void
    {
        $message = $this->proposal(['type' => 'hours', 'data' => ['days' => []]]);

        $this->applyAction($message, ['days' => [
            ['weekday' => 2, 'active' => true, 'ranges' => [['opens_at' => '09:00', 'closes_at' => '12:00'], ['opens_at' => '13:00', 'closes_at' => '18:00']]],
        ]])->assertSessionHasNoErrors();

        $hours = BusinessHour::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->get();
        $this->assertCount(2, $hours);
        $this->assertSame('Terça-feira', $message->fresh()->actions[0]['data']['days'][0]['label']);
    }

    public function test_confirming_contact_rules_and_colors(): void
    {
        $message = AssistantMessage::create([
            'tenant_id' => $this->tenant->id,
            'role' => 'assistant',
            'content' => 'Confira.',
            'actions' => [
                ['type' => 'contact', 'data' => [], 'status' => 'pending', 'result' => null],
                ['type' => 'rules', 'data' => [], 'status' => 'pending', 'result' => null],
                ['type' => 'colors', 'data' => [], 'status' => 'pending', 'result' => null],
            ],
        ]);

        $this->applyAction($message, ['phone' => '(11) 99999-8888', 'address' => 'Rua A, 10'], 0)->assertSessionHasNoErrors();
        $this->applyAction($message, ['min_notice_minutes' => 120, 'max_advance_days' => null], 1)->assertSessionHasNoErrors();
        $this->applyAction($message, ['primary_color' => 'vermelho'], 2)->assertSessionHasErrors('data.primary_color');
        $this->applyAction($message, ['primary_color' => '#BE185D', 'secondary_color' => '#18181B'], 2)->assertSessionHasNoErrors();

        $tenant = $this->tenant->fresh();
        $this->assertSame('Rua A, 10', $tenant->address);
        $this->assertSame(120, $tenant->min_notice_minutes);
        $this->assertSame('#BE185D', $tenant->primary_color);
        $this->assertSame(['applied', 'applied', 'applied'], array_column($message->fresh()->actions, 'status'));
    }

    public function test_confirming_the_team_turns_professionals_on(): void
    {
        $corte = $this->makeService($this->tenant, 1, ['name' => 'Corte']);
        $message = $this->proposal(['type' => 'team', 'data' => []]);

        $this->applyAction($message, ['people' => [['name' => 'Rodrigo', 'role' => 'Barbeiro', 'services' => ['corte']]]])->assertSessionHasNoErrors();

        $rodrigo = Professional::query()->withoutGlobalScope('tenant')->sole();
        $this->assertSame('Rodrigo', $rodrigo->name);
        $this->assertSame([$corte->id], $rodrigo->services()->pluck('services.id')->all());
        $this->assertTrue($this->tenant->fresh()->professionals_enabled);
    }

    public function test_importing_the_agenda_books_through_the_engine(): void
    {
        $corte = $this->makeService($this->tenant, 1, ['name' => 'Corte']);
        $other = $this->makeTenant(['slug' => 'outro']);
        $foreign = $this->makeService($other, 1, ['name' => 'Corte']);
        $date = $this->nextWeekday();
        $message = $this->proposal(['type' => 'appointments', 'data' => []]);

        $this->applyAction($message, ['items' => [
            ['date' => $date, 'time' => '10:00', 'service_id' => $foreign->id, 'customer_name' => 'Ana', 'customer_phone' => '(11) 98888-7777'],
        ]])->assertSessionHasErrors('data.items.0.service_id');

        $this->applyAction($message, ['items' => [
            ['date' => $date, 'time' => '10:00', 'service_id' => $corte->id, 'customer_name' => 'Ana', 'customer_phone' => ''],
        ]])->assertSessionHasErrors('data.items.0.customer_phone');

        $this->applyAction($message, ['items' => [
            ['date' => CarbonImmutable::yesterday()->toDateString(), 'time' => '10:00', 'service_id' => $corte->id, 'customer_name' => 'Ana', 'customer_phone' => '(11) 98888-7777'],
        ]])->assertSessionHasErrors('data.items.0.date');

        $this->applyAction($message, ['items' => [
            ['date' => $date, 'time' => '10:00', 'service_id' => $corte->id, 'customer_name' => 'Ana', 'customer_phone' => '(11) 98888-7777'],
            ['date' => $date, 'time' => '10:00', 'service_id' => $corte->id, 'customer_name' => 'Bia', 'customer_phone' => '(11) 97777-6666'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(['Ana'], Appointment::query()->withoutGlobalScope('tenant')->pluck('customer_name')->all());
        $this->assertStringContainsString('Ficaram de fora', $message->fresh()->actions[0]['result']);
    }

    public function test_discarding_keeps_everything_as_is(): void
    {
        $message = $this->proposal(['type' => 'services', 'data' => ['items' => [['name' => 'Corte']]]]);

        $this->actingAs($this->owner)->delete($this->url("/painel/assistente/mensagens/{$message->id}/acoes/0"))->assertRedirect();

        $this->assertSame('discarded', $message->fresh()->actions[0]['status']);
        $this->assertSame(0, Service::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_products_mode_only_gets_the_matching_proposals(): void
    {
        $this->tenant->update(['mode' => TenantMode::Produtos]);
        $this->fakeReply(['messages' => ['Ok'], 'actions' => [
            ['type' => 'team', 'people' => [['name' => 'Ana', 'role' => null, 'services' => []]]],
            ['type' => 'contact', 'phone' => '11999998888', 'address' => null],
        ], 'suggestions' => []]);

        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['text' => 'Oi']);

        $this->assertSame(['contact'], array_column(AssistantMessage::query()->where('role', 'assistant')->sole()->actions, 'type'));
    }

    public function test_access_is_owner_only_module_bound_and_tenant_scoped(): void
    {
        $staff = User::factory()->staffOf($this->tenant)->create();
        $this->actingAs($staff)->get($this->url('/painel/assistente'))->assertForbidden();

        $other = $this->makeTenant(['slug' => 'outro']);
        $foreign = AssistantMessage::create(['tenant_id' => $other->id, 'role' => 'assistant', 'content' => 'x', 'actions' => [['type' => 'contact', 'data' => [], 'status' => 'pending', 'result' => null]]]);
        $this->applyAction($foreign, ['phone' => '11999998888'])->assertNotFound();
    }

    public function test_the_module_can_be_turned_off(): void
    {
        app(\App\Services\TenantService::class)->updateModules($this->tenant, ['assistant' => false]);
        app(\App\Support\TenantContext::class)->set(null);

        $this->actingAs($this->owner)->get($this->url('/painel/assistente'))->assertNotFound();
        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['text' => 'Oi'])->assertNotFound();
    }

    public function test_old_conversations_are_purged_and_never_audited(): void
    {
        $old = AssistantMessage::create(['tenant_id' => $this->tenant->id, 'role' => 'user', 'content' => 'Ana 11999998888']);
        $old->forceFill(['created_at' => now()->subDays(AssistantService::RETENTION_DAYS + 1)])->saveQuietly();
        AssistantMessage::create(['tenant_id' => $this->tenant->id, 'role' => 'user', 'content' => 'recente']);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertSame(['recente'], AssistantMessage::query()->withoutGlobalScope('tenant')->pluck('content')->all());
        $this->assertSame(0, AuditLog::query()->where('auditable_type', 'AssistantMessage')->count());
    }

    public function test_without_a_key_nothing_is_called(): void
    {
        config(['services.anthropic.key' => null]);
        $this->fakeReply(['messages' => ['Ok'], 'actions' => [], 'suggestions' => []]);

        $this->actingAs($this->owner)->post($this->url('/painel/assistente/mensagens'), ['text' => 'Oi'])->assertSessionHasErrors('text');
        $this->assertSame([], $this->calls);
    }

    public function test_a_business_from_prospecting_is_told_its_samples_are_samples(): void
    {
        $admin = User::factory()->create(['role' => \App\Enums\UserRole::Admin, 'tenant_id' => null]);
        \App\Models\Prospect::create(['user_id' => $admin->id, 'name' => 'Barbearia', 'niche' => 'barbearia', 'status' => \App\Enums\ProspectStatus::Fechou, 'demo_tenant_id' => $this->tenant->id]);
        BusinessHour::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->forceDelete();
        app(\App\Services\ProspectService::class)->applyTemplate($this->tenant, \App\Support\DemoTemplates::get('barbearia'));
        $real = $this->makeService($this->tenant, 1, ['name' => 'Platinado']);

        $this->actingAs($this->owner)->get($this->url('/painel/assistente'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('guide.0.key', 'examples')
                ->where('guide.0.done', false)
                ->where('guide.1.key', 'services')
                ->where('guide.1.done', true)
                ->where('guide.2.key', 'hours')
                ->where('guide.2.done', false));

        $corte = Service::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('name', 'Corte masculino')->sole();
        $barba = Service::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('name', 'Barba')->sole();
        Appointment::factory()->create(['tenant_id' => $this->tenant->id, 'service_id' => $barba->id, 'scheduled_date' => $this->nextWeekday(), 'start_time' => '10:00:00', 'end_time' => '10:30:00']);

        $message = $this->proposal(['type' => 'examples', 'data' => []]);
        $this->applyAction($message, ['items' => [['id' => $corte->id, 'name' => 'Corte masculino'], ['id' => $barba->id, 'name' => 'Barba']]])->assertSessionHasNoErrors();

        $this->assertSoftDeleted($corte);
        $this->assertFalse($barba->fresh()->active);
        $this->assertTrue($real->fresh()->active);
        $this->assertStringContainsString('desativado', $message->fresh()->actions[0]['result']);
    }
}
