<?php

namespace Tests\Feature;

use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SetupAssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class SetupAssistantTest extends TenantTestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.anthropic.key' => 'test-key']);
        $this->tenant = $this->makeTenant(['slot_interval_minutes' => 30]);
        $this->owner = $this->makeOwner($this->tenant);
    }

    protected function fakeAnswer(array $json, ?callable $check = null): void
    {
        $this->partialMock(SetupAssistantService::class, function ($mock) use ($json, $check) {
            $mock->shouldAllowMockingProtectedMethods()
                ->shouldReceive('request')
                ->andReturnUsing(function (string $model, string $system, array $content) use ($json, $check) {
                    if ($check) {
                        $check($model, $content);
                    }

                    return ['json' => $json, 'stop_reason' => 'end_turn', 'input_tokens' => 100, 'output_tokens' => 50];
                });
        });
    }

    protected function answer(): array
    {
        return [
            'services' => [
                ['name' => 'Corte masculino', 'description' => null, 'price' => 40, 'minutes' => 30],
                ['name' => 'Corte e barba', 'description' => 'Com toalha quente', 'price' => 65, 'minutes' => 50],
                ['name' => '', 'description' => null, 'price' => 10, 'minutes' => 10],
                ['name' => 'Sob consulta', 'description' => null, 'price' => -5, 'minutes' => 9999],
            ],
            'hours' => [
                ['weekday' => 1, 'opens_at' => '13:00', 'closes_at' => '19:00'],
                ['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '12:00'],
                ['weekday' => 6, 'opens_at' => '08:00', 'closes_at' => '14:00'],
                ['weekday' => 2, 'opens_at' => '19:00', 'closes_at' => '09:00'],
                ['weekday' => 3, 'opens_at' => '25:00', 'closes_at' => '26:00'],
            ],
            'notes' => 'O preço da sobrancelha não estava legível.',
        ];
    }

    public function test_text_becomes_a_clean_draft_without_saving_anything(): void
    {
        $this->fakeAnswer($this->answer(), function (string $model, array $content) {
            $this->assertSame('claude-haiku-5-5', $model);
            $this->assertSame('text', $content[0]['type']);
        });

        $this->actingAs($this->owner)
            ->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/ler'), ['text' => 'Corte 40, barba 30'])
            ->assertRedirect();

        $this->assertSame(0, Service::query()->withoutGlobalScope('tenant')->count());

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, '/painel/configurar-com-ia'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/SetupAssistant')
                ->where('enabled', true)
                ->has('draft.services', 3)
                ->where('draft.services.0.name', 'Corte masculino')
                ->where('draft.services.2.name', 'Sob consulta')
                ->where('draft.services.2.price', null)
                ->where('draft.services.2.minutes', null)
                ->has('draft.days', 2)
                ->where('draft.days.0.weekday', 1)
                ->where('draft.days.0.ranges.0.opens_at', '09:00')
                ->where('draft.days.1.weekday', 6)
                ->where('draft.notes', 'O preço da sobrancelha não estava legível.'));
    }

    public function test_a_photo_goes_to_the_image_model(): void
    {
        $this->fakeAnswer($this->answer(), function (string $model, array $content) {
            $this->assertSame('claude-sonnet-5-5', $model);
            $this->assertSame('image', $content[0]['type']);
            $this->assertSame('base64', $content[0]['source']['type']);
        });

        $this->actingAs($this->owner)
            ->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/ler'), ['image' => UploadedFile::fake()->image('tabela.jpg')])
            ->assertSessionHasNoErrors();
    }

    public function test_applying_creates_services_and_replaces_hours(): void
    {
        BusinessHour::create(['tenant_id' => $this->tenant->id, 'weekday' => 3, 'opens_at' => '10:00:00', 'closes_at' => '16:00:00', 'active' => true]);

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/cadastrar'), [
            'services' => [
                ['name' => 'Corte masculino', 'description' => null, 'price' => 40, 'minutes' => 30],
                ['name' => 'Corte e barba', 'description' => 'Com toalha quente', 'price' => 65, 'minutes' => 50],
                ['name' => 'Avaliação', 'description' => null, 'price' => null, 'minutes' => null],
            ],
            'apply_hours' => true,
            'days' => [
                ['weekday' => 1, 'active' => true, 'ranges' => [['opens_at' => '09:00', 'closes_at' => '12:00'], ['opens_at' => '13:00', 'closes_at' => '19:00']]],
            ],
        ])->assertRedirect($this->tenantUrl($this->tenant, '/painel/servicos'));

        $services = Service::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->get()->keyBy('name');
        $this->assertCount(3, $services);
        $this->assertSame(1, $services['Corte masculino']->slots);
        $this->assertSame(2, $services['Corte e barba']->slots);
        $this->assertSame(1, $services['Avaliação']->slots);
        $this->assertNull($services['Avaliação']->price);
        $this->assertTrue($services['Corte e barba']->active);

        $hours = BusinessHour::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->get();
        $this->assertCount(2, $hours);
        $this->assertSame([1], $hours->map(fn ($hour) => $hour->weekday->value)->unique()->values()->all());
    }

    public function test_hours_stay_untouched_when_the_box_is_unchecked(): void
    {
        $before = BusinessHour::query()->withoutGlobalScope('tenant')->pluck('id')->sort()->values()->all();

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/cadastrar'), [
            'services' => [['name' => 'Corte', 'price' => 40, 'minutes' => 30]],
            'apply_hours' => false,
            'days' => [['weekday' => 1, 'active' => true, 'ranges' => [['opens_at' => '09:00', 'closes_at' => '12:00']]]],
        ])->assertSessionHasNoErrors();

        $this->assertSame($before, BusinessHour::query()->withoutGlobalScope('tenant')->pluck('id')->sort()->values()->all());
        $this->assertSame(1, Service::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_reading_needs_text_or_a_photo(): void
    {
        $this->actingAs($this->owner)
            ->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/ler'), ['text' => ''])
            ->assertSessionHasErrors('text');
    }

    public function test_an_unreadable_answer_shows_a_friendly_error(): void
    {
        $this->fakeAnswer(['services' => [], 'hours' => [], 'notes' => '']);

        $this->actingAs($this->owner)
            ->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/ler'), ['text' => 'oi'])
            ->assertSessionHasErrors('text');
    }

    public function test_without_a_key_nothing_is_called(): void
    {
        config(['services.anthropic.key' => null]);

        $this->actingAs($this->owner)
            ->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/ler'), ['text' => 'Corte 40'])
            ->assertSessionHasErrors('text');

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, '/painel/configurar-com-ia'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('enabled', false));
    }

    public function test_reading_is_limited_per_business_per_day(): void
    {
        $this->fakeAnswer($this->answer());
        RateLimiter::clear('setup-assistant:day:'.$this->tenant->id);

        for ($attempt = 0; $attempt < SetupAssistantService::DAILY_LIMIT; $attempt++) {
            RateLimiter::hit(md5('setup-assistant'.'setup-assistant:day:'.$this->tenant->id), 86400);
        }

        $this->actingAs($this->owner)
            ->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/ler'), ['text' => 'Corte 40'])
            ->assertSessionHasErrors(['text' => 'Você já usou o preenchimento automático várias vezes hoje. Tente amanhã ou cadastre pelo formulário.']);
    }

    public function test_staff_cannot_use_it(): void
    {
        $staff = User::factory()->staffOf($this->tenant)->create();

        $this->actingAs($staff)->get($this->tenantUrl($this->tenant, '/painel/configurar-com-ia'))->assertForbidden();
        $this->actingAs($staff)->post($this->tenantUrl($this->tenant, '/painel/configurar-com-ia/cadastrar'), [
            'services' => [['name' => 'Corte']],
        ])->assertForbidden();
    }
}
