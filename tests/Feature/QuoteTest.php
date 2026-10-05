<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\QuoteAttachmentKind;
use App\Enums\QuoteForm;
use App\Enums\QuoteStatus;
use App\Events\QuoteAlert;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CustomerService;
use App\Services\PaymentService;
use App\Services\QuoteService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class QuoteTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function tattoo(Tenant $tenant): Service
    {
        return $this->makeService($tenant, attributes: ['name' => 'Tatuagem sob medida', 'price' => null, 'quote_form' => QuoteForm::Tatuagem]);
    }

    protected function request(Tenant $tenant, Service $service, array $extra = []): QuoteRequest
    {
        $this->post($this->tenantUrl($tenant, '/orcamento'), array_merge([
            'service_id' => $service->id,
            'description' => 'Uma rosa em traço fino no antebraço',
            'details' => ['body_part' => 'Antebraço', 'size' => '10 a 20 cm', 'color' => 'Preto e cinza', 'invented' => 'x'],
            'preferred_days' => [3, 5],
            'customer_name' => 'Camila Souza',
            'customer_phone' => '(67) 99999-0000',
        ], $extra))->assertRedirect();

        return QuoteRequest::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    protected function respond(Tenant $tenant, QuoteRequest $quote, array $data = []): void
    {
        $owner = User::where('tenant_id', $tenant->id)->first() ?? $this->makeOwner($tenant);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/responder"), array_merge([
            'price' => 900,
            'duration_minutes' => 240,
            'sessions' => 1,
            'reply' => 'Dá para fazer em uma sessão.',
        ], $data))->assertRedirect();

        auth()->logout();
    }

    public function test_a_quote_service_opens_the_request_form_and_cannot_be_booked_directly(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->tattoo($tenant);

        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('services.0.requires_quote', true));

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano',
            'customer_phone' => '(11) 99999-0000',
        ])->assertSessionHasErrors('service_id');

        $this->assertSame(0, Appointment::withoutGlobalScope('tenant')->count());

        $this->get($this->tenantUrl($tenant, '/orcamento?servico='.$service->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/QuoteRequest')
                ->where('selectedService', $service->id)
                ->has('services.0.questions', 3));
    }

    public function test_a_request_keeps_the_answers_and_private_photos_and_warns_the_owner(): void
    {
        Storage::fake('local');
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $service = $this->tattoo($tenant);

        $quote = $this->request($tenant, $service, ['images' => [UploadedFile::fake()->image('rosa.jpg'), UploadedFile::fake()->image('braco.png')]]);

        $this->assertSame(QuoteStatus::Novo, $quote->status);
        $this->assertSame(['body_part' => 'Antebraço', 'size' => '10 a 20 cm', 'color' => 'Preto e cinza'], $quote->details);
        $this->assertSame([3, 5], $quote->preferred_days);
        $this->assertNotNull($quote->customer_id);
        $this->assertCount(2, $quote->attachments);
        Storage::disk('local')->assertExists($quote->attachments->first()->path);
        Event::assertDispatched(QuoteAlert::class, fn (QuoteAlert $event) => $event->tenant->is($tenant) && str_contains($event->url, (string) $quote->id));

        $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/Quote')
                ->where('quote.status', QuoteStatus::Novo->value)
                ->where('quote.price', null)
                ->has('quote.images', 2));

        $image = $quote->attachments->first();
        $this->get($this->tenantUrl($tenant, "/orcamento/{$quote->code}/fotos/{$image->id}"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($this->tenantUrl($tenant, '/orcamento/codigoerrado123456'))->assertNotFound();
    }

    public function test_the_answer_lets_the_customer_book_only_where_the_whole_session_fits(): void
    {
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $service = $this->tattoo($tenant);
        $quote = $this->request($tenant, $service);
        $date = $this->nextWeekday();

        Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'scheduled_date' => $date,
            'start_time' => '14:00:00',
            'end_time' => '14:30:00',
        ]);

        $this->respond($tenant, $quote);
        $quote->refresh();

        $this->assertSame(QuoteStatus::Respondido, $quote->status);
        $this->assertNotNull($quote->valid_until);

        $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.price', 900)
                ->where('quote.duration_label', '4 horas')
                ->where('quote.bookable', true));

        $slots = collect($this->getJson($this->tenantUrl($tenant, "/orcamento/{$quote->code}/disponibilidade?date={$date}"))->json('slots'))->keyBy('time');

        $this->assertTrue($slots['09:00']['available']);
        $this->assertSame('13:00', $slots['09:00']['end_time']);
        $this->assertTrue($slots['10:00']['available']);
        $this->assertFalse($slots['10:30']['available']);
        $this->assertFalse($slots['11:00']['available']);
        $this->assertFalse($slots['14:30']['available']);

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $date, 'start_time' => '11:00'])
            ->assertSessionHasErrors('start_time');

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $date, 'start_time' => '09:00'])
            ->assertRedirect('/orcamento/'.$quote->code);

        $appointment = Appointment::withoutGlobalScope('tenant')->where('quote_request_id', $quote->id)->firstOrFail();
        $this->assertSame('13:00:00', $appointment->end_time);
        $this->assertSame(8, $appointment->slots);
        $this->assertEquals(900, $appointment->price);
        $this->assertSame('Camila Souza', $appointment->customer_name);
        $this->assertSame(QuoteStatus::Agendado, $quote->fresh()->status);

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(3), 'start_time' => '09:00'])
            ->assertSessionHasErrors('start_time');
    }

    public function test_a_work_in_several_sessions_books_each_one_with_its_share_of_the_price(): void
    {
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $quote = $this->request($tenant, $this->tattoo($tenant));
        $this->respond($tenant, $quote, ['price' => 1500, 'sessions' => 2, 'duration_minutes' => 180]);

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(1), 'start_time' => '09:00'])->assertRedirect();
        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(3), 'start_time' => '09:00'])->assertRedirect();
        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(5), 'start_time' => '09:00'])->assertSessionHasErrors('start_time');

        $prices = Appointment::withoutGlobalScope('tenant')->where('quote_request_id', $quote->id)->pluck('price')->map(fn ($price) => (float) $price)->all();
        $this->assertSame([750.0, 750.0], $prices);
    }

    public function test_the_queue_is_only_for_the_owner_and_never_shows_another_business(): void
    {
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $quote = $this->request($tenant, $this->tattoo($tenant));

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/orcamentos'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Panel/Quotes/Index')
                ->where('selected.id', $quote->id)
                ->where('selected.details.0.value', 'Antebraço')
                ->where('counts.'.QuoteStatus::Novo->value, 1));

        $staff = User::factory()->staffOf($tenant)->create();
        $this->actingAs($staff)->get($this->tenantUrl($tenant, '/painel/orcamentos'))->assertForbidden();

        app(TenantContext::class)->set(null);
        $other = $this->makeTenant(['slug' => 'outro']);
        $otherOwner = $this->makeOwner($other);
        $this->actingAs($otherOwner)->post($this->tenantUrl($other, "/painel/orcamentos/{$quote->id}/responder"), ['price' => 1, 'duration_minutes' => 60, 'sessions' => 1])->assertNotFound();
        $this->get($this->tenantUrl($other, '/orcamento/'.$quote->code))->assertNotFound();
    }

    public function test_refusing_closes_the_request_and_the_customer_sees_the_message(): void
    {
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $quote = $this->request($tenant, $this->tattoo($tenant));

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/recusar"), ['reply' => 'Não faço esse estilo.'])->assertRedirect();
        auth()->logout();

        $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.status', QuoteStatus::Recusado->value)
                ->where('quote.reply', 'Não faço esse estilo.')
                ->where('quote.bookable', false));
    }

    public function test_removing_the_customer_for_good_erases_the_request_text_and_photos(): void
    {
        Storage::fake('local');
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $quote = $this->request($tenant, $this->tattoo($tenant), ['images' => [UploadedFile::fake()->image('rosa.jpg')]]);
        $path = $quote->attachments->first()->path;

        app(CustomerService::class)->anonymizeHistory([$quote->customer_id]);

        $quote = QuoteRequest::withoutGlobalScope('tenant')->find($quote->id);
        $this->assertSame(Customer::REMOVED_NAME, $quote->customer_name);
        $this->assertSame(Customer::REMOVED_NAME, $quote->description);
        $this->assertNull($quote->details);
        $this->assertCount(0, $quote->attachments);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_the_robot_trap_and_bad_files_are_refused(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->tattoo($tenant);

        $this->post($this->tenantUrl($tenant, '/orcamento'), [
            'service_id' => $service->id,
            'description' => 'Uma rosa em traço fino no antebraço',
            'customer_name' => 'Robô',
            'customer_phone' => '(67) 99999-0000',
            'website' => 'http://spam',
            'images' => [UploadedFile::fake()->create('virus.svg', 10, 'image/svg+xml')],
        ])->assertSessionHasErrors(['website', 'images.0']);

        $this->assertSame(0, QuoteRequest::withoutGlobalScope('tenant')->count());
    }

    protected function owner(Tenant $tenant): User
    {
        return User::where('tenant_id', $tenant->id)->first() ?? $this->makeOwner($tenant);
    }

    protected function enablePix(Tenant $tenant, int $hours = 24): void
    {
        $this->actingAs($this->owner($tenant))->put($this->tenantUrl($tenant, '/painel/orcamentos/pix'), [
            'pix_key' => 'estudio@exemplo.com',
            'pix_name' => 'Rafael Tinta',
            'quote_deposit_hours' => $hours,
        ])->assertRedirect();

        auth()->logout();
    }

    protected function bookWithDeposit(Tenant $tenant, array $answer = []): QuoteRequest
    {
        $this->enablePix($tenant);
        $quote = $this->request($tenant, $this->tattoo($tenant));
        $this->respond($tenant, $quote, array_merge(['deposit' => 150], $answer));

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(3), 'start_time' => '09:00'])
            ->assertRedirect('/orcamento/'.$quote->code);

        return $quote->fresh();
    }

    public function test_a_deposit_needs_the_pix_key_and_cannot_be_more_than_one_session(): void
    {
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        $quote = $this->request($tenant, $this->tattoo($tenant));
        $url = $this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/responder");
        $answer = ['price' => 900, 'duration_minutes' => 240, 'sessions' => 2];

        $this->actingAs($owner)->post($url, $answer + ['deposit' => 150])->assertSessionHasErrors('deposit');

        $this->put($this->tenantUrl($tenant, '/painel/orcamentos/pix'), ['pix_key' => 'estudio@exemplo.com', 'quote_deposit_hours' => 5])->assertSessionHasErrors('quote_deposit_hours');
        $this->put($this->tenantUrl($tenant, '/painel/orcamentos/pix'), ['pix_key' => 'estudio@exemplo.com', 'quote_deposit_hours' => 24])->assertRedirect();

        $this->post($url, $answer + ['deposit' => 451])->assertSessionHasErrors('deposit');
        $this->post($url, $answer + ['deposit' => 150])->assertSessionHasNoErrors();

        $this->assertEquals(150, $quote->fresh()->deposit);

        $staff = User::factory()->staffOf($tenant)->create();
        $this->actingAs($staff)->put($this->tenantUrl($tenant, '/painel/orcamentos/pix'), ['pix_key' => 'outra', 'quote_deposit_hours' => 24])->assertForbidden();
    }

    public function test_the_deposit_holds_the_slot_and_the_studio_confirms_the_receipt(): void
    {
        Storage::fake('local');
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $quote = $this->bookWithDeposit($tenant);
        $appointment = Appointment::withoutGlobalScope('tenant')->where('quote_request_id', $quote->id)->firstOrFail();

        $this->assertSame(QuoteStatus::AguardandoSinal, $quote->status);
        $this->assertSame(AppointmentStatus::Pendente, $appointment->status);
        $this->assertTrue($quote->deposit_due_at->between(now()->addHours(23), now()->addHours(24)->addMinute()));

        $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.deposit', 150)
                ->where('quote.pix_key', 'estudio@exemplo.com')
                ->where('quote.bookable', false)
                ->where('quote.receipt', null)
                ->where('quote.steps.3.state', 'now'));

        $receiptUrl = $this->tenantUrl($tenant, "/orcamento/{$quote->code}/comprovante");
        $this->post($receiptUrl, ['receipt' => UploadedFile::fake()->create('virus.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('receipt');
        $this->post($receiptUrl, ['receipt' => UploadedFile::fake()->image('pix.jpg')])->assertRedirect();
        $this->post($receiptUrl, ['receipt' => UploadedFile::fake()->create('pix.pdf', 40, 'application/pdf')])->assertRedirect();

        $quote->refresh();
        $receipts = $quote->attachments->where('kind', QuoteAttachmentKind::Comprovante);
        $this->assertSame(QuoteStatus::ConferirComprovante, $quote->status);
        $this->assertCount(1, $receipts);
        $this->assertSame('application/pdf', $receipts->first()->mime);
        Event::assertDispatched(QuoteAlert::class, fn (QuoteAlert $event) => str_contains($event->title, 'enviou o comprovante'));
        $this->get($this->tenantUrl($tenant, "/orcamento/{$quote->code}/fotos/{$receipts->first()->id}"))->assertOk();

        $owner = $this->owner($tenant);
        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/sinal/nao-recebi"))->assertRedirect();
        auth()->logout();

        $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('quote.status', QuoteStatus::AguardandoSinal->value)
                ->where('quote.deposit_refused', true));

        $this->post($receiptUrl, ['receipt' => UploadedFile::fake()->image('pix-de-novo.png')])->assertRedirect();

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/sinal"))->assertRedirect();

        $quote->refresh();
        $appointment->refresh();
        $this->assertSame(QuoteStatus::Agendado, $quote->status);
        $this->assertNotNull($quote->deposit_paid_at);
        $this->assertSame(AppointmentStatus::Confirmado, $appointment->status);
        $this->assertEquals(150, $appointment->deposit_paid);
        $this->assertStringContainsString(rawurlencode('Recebi o seu sinal'), app(QuoteService::class)->whatsappLink($quote));

        $appointment->update(['status' => AppointmentStatus::Concluido]);
        $pending = app(PaymentService::class)->pending($tenant);
        $this->assertEquals(750, $pending->first()->amountToCharge());
        $this->assertEquals(750, app(PaymentService::class)->summary($tenant)['total']);
    }

    public function test_the_slot_is_released_when_the_deposit_does_not_arrive_in_time(): void
    {
        Storage::fake('local');
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $waiting = $this->bookWithDeposit($tenant);

        $checking = $this->request($tenant, $this->tattoo($tenant));
        $this->respond($tenant, $checking, ['deposit' => 100]);
        $this->post($this->tenantUrl($tenant, "/orcamento/{$checking->code}/agendar"), ['scheduled_date' => $this->nextWeekday(3), 'start_time' => '14:00'])->assertRedirect();
        $this->post($this->tenantUrl($tenant, "/orcamento/{$checking->code}/comprovante"), ['receipt' => UploadedFile::fake()->image('pix.jpg')])->assertRedirect();

        $this->travel(2)->hours();
        $this->artisan('marcai:orcamentos-sinal')->assertSuccessful();
        $this->assertSame(QuoteStatus::AguardandoSinal, $waiting->fresh()->status);

        $this->travel(23)->hours();
        $this->artisan('marcai:orcamentos-sinal')->expectsOutput('1 horário liberado por falta de sinal.')->assertSuccessful();

        $waiting->refresh();
        $this->assertSame(QuoteStatus::Respondido, $waiting->status);
        $this->assertNull($waiting->deposit_due_at);
        $this->assertSame(AppointmentStatus::Cancelado, Appointment::withoutGlobalScope('tenant')->where('quote_request_id', $waiting->id)->first()->status);
        $this->assertTrue(app(QuoteService::class)->bookable($waiting));
        $this->assertSame(QuoteStatus::ConferirComprovante, $checking->fresh()->status);
        Event::assertDispatched(QuoteAlert::class, fn (QuoteAlert $event) => str_contains($event->title, 'não chegou no prazo'));
    }

    public function test_a_receipt_is_only_taken_while_the_deposit_is_awaited(): void
    {
        Storage::fake('local');
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $quote = $this->request($tenant, $this->tattoo($tenant));
        $this->respond($tenant, $quote);

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/comprovante"), ['receipt' => UploadedFile::fake()->image('pix.jpg')])
            ->assertSessionHasErrors('receipt');

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(3), 'start_time' => '09:00'])->assertRedirect();
        $this->assertSame(QuoteStatus::Agendado, $quote->fresh()->status);

        $this->actingAs($this->owner($tenant))->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/sinal"))->assertSessionHasErrors('deposit');
    }

    public function test_the_draft_comes_after_the_deposit_and_the_customer_approves_or_asks_for_changes(): void
    {
        Storage::fake('local');
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $quote = $this->bookWithDeposit($tenant, ['needs_draft' => true]);
        $owner = $this->owner($tenant);

        $this->actingAs($owner)->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/rascunho"), ['attachments' => [UploadedFile::fake()->image('cedo.jpg')]])
            ->assertSessionHasErrors('attachments');

        $this->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/sinal"))->assertRedirect();
        $this->assertSame(QuoteStatus::FazerRascunho, $quote->fresh()->status);

        $draftUrl = $this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/rascunho");
        $this->post($draftUrl, ['attachments' => [UploadedFile::fake()->create('virus.svg', 10, 'image/svg+xml')]])->assertSessionHasErrors('attachments.0');
        $this->post($draftUrl, ['attachments' => [UploadedFile::fake()->image('v1.jpg')], 'draft_note' => 'Primeira versão'])->assertRedirect();
        auth()->logout();

        $quote->refresh();
        $this->assertSame(QuoteStatus::RascunhoEnviado, $quote->status);
        $this->assertStringContainsString(rawurlencode('rascunho do seu desenho'), app(QuoteService::class)->whatsappLink($quote));

        $page = fn () => $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code));
        $page()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('quote.drafts', 1)
            ->where('quote.draft_note', 'Primeira versão')
            ->has('quote.images', 0));

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/rascunho/ajuste"), ['feedback' => ''])->assertSessionHasErrors('feedback');
        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/rascunho/ajuste"), ['feedback' => 'Folhas menores, por favor'])->assertRedirect();

        $this->assertSame(QuoteStatus::FazerRascunho, $quote->fresh()->status);
        Event::assertDispatched(QuoteAlert::class, fn (QuoteAlert $event) => str_contains($event->title, 'pediu um ajuste'));
        $page()->assertInertia(fn (AssertableInertia $page) => $page->has('quote.drafts', 0)->where('quote.draft_feedback', 'Folhas menores, por favor'));

        $first = $quote->fresh()->attachments->firstWhere('kind', QuoteAttachmentKind::Rascunho);
        $this->actingAs($owner)->post($draftUrl, ['attachments' => [UploadedFile::fake()->image('v2.jpg'), UploadedFile::fake()->image('v2-detalhe.jpg')]])->assertRedirect();
        auth()->logout();
        Storage::disk('local')->assertMissing($first->path);

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/rascunho/aprovar"))->assertRedirect();

        $quote->refresh();
        $this->assertSame(QuoteStatus::Agendado, $quote->status);
        $this->assertNotNull($quote->draft_approved_at);
        $page()->assertInertia(fn (AssertableInertia $page) => $page->has('quote.drafts', 2)->where('quote.draft_approved', true)->where('quote.steps.4.label', 'Rascunho aprovado'));

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/rascunho/aprovar"))->assertSessionHasErrors('feedback');
    }

    public function test_without_deposit_the_draft_starts_at_booking_and_can_be_skipped(): void
    {
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $quote = $this->request($tenant, $this->tattoo($tenant));
        $this->respond($tenant, $quote, ['price' => 1000, 'sessions' => 2, 'needs_draft' => true]);

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(1), 'start_time' => '09:00'])->assertRedirect();
        $this->assertSame(QuoteStatus::FazerRascunho, $quote->fresh()->status);

        $this->post($this->tenantUrl($tenant, "/orcamento/{$quote->code}/agendar"), ['scheduled_date' => $this->nextWeekday(3), 'start_time' => '09:00'])->assertRedirect();
        $this->assertSame(QuoteStatus::FazerRascunho, $quote->fresh()->status);
        $this->assertSame(2, app(QuoteService::class)->bookedSessions($quote));

        $this->actingAs($this->owner($tenant))->post($this->tenantUrl($tenant, "/painel/orcamentos/{$quote->id}/rascunho/pular"))->assertRedirect();
        $this->assertSame(QuoteStatus::Agendado, $quote->fresh()->status);
        $this->assertFalse($quote->fresh()->needs_draft);
    }

    public function test_browsing_the_quote_page_does_not_use_up_the_limit_of_the_actions(): void
    {
        Storage::fake('local');
        Event::fake([QuoteAlert::class]);
        $tenant = $this->makeTenant();
        $quote = $this->bookWithDeposit($tenant);
        $receiptUrl = $this->tenantUrl($tenant, "/orcamento/{$quote->code}/comprovante");

        foreach (range(1, 15) as $ignored) {
            $this->get($this->tenantUrl($tenant, '/orcamento/'.$quote->code))->assertOk();
        }

        $this->post($receiptUrl, ['receipt' => UploadedFile::fake()->image('pix.jpg')])->assertSessionHasNoErrors();
        $this->assertSame(QuoteStatus::ConferirComprovante, $quote->fresh()->status);

        foreach (range(1, 9) as $ignored) {
            $this->post($receiptUrl, ['receipt' => UploadedFile::fake()->image('pix.jpg')]);
        }

        $this->post($receiptUrl, ['receipt' => UploadedFile::fake()->image('pix.jpg')])->assertSessionHasErrors('receipt');
    }
}
