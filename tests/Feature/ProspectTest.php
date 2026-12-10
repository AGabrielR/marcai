<?php

namespace Tests\Feature;

use App\Enums\ProspectStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantMode;
use App\Enums\UserRole;
use App\Models\BusinessHour;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Prospect;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PlatformDigestService;
use App\Services\ProspectService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ProspectTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true, 'email' => 'admin@agenda.local', 'name' => 'Antonio Gabriel']);
    }

    protected function seller(string $email = 'camila@agenda.local'): User
    {
        $partner = Partner::create(['name' => 'Parceira '.$email, 'slug' => \Illuminate\Support\Str::slug($email)]);

        return User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => $partner->id, 'active' => true, 'email' => $email, 'phone' => null, 'name' => 'Camila Ferraz']);
    }

    protected function service(): ProspectService
    {
        return app(ProspectService::class);
    }

    public function test_a_pasted_line_finds_the_phone_and_the_instagram_in_any_order(): void
    {
        $service = $this->service();

        $this->assertSame(
            ['name' => 'Barbearia do Zé', 'phone' => '67999991234', 'instagram' => 'barbeariadoze'],
            $service->parseLine('Barbearia do Zé (67) 99999-1234 @barbeariadoze')
        );
        $this->assertSame(
            ['name' => 'Studio Ana', 'phone' => '67988880000', 'instagram' => null],
            $service->parseLine('Studio Ana; 67 8888-0000')
        );
        $this->assertSame(
            ['name' => '@salaodamaria', 'phone' => null, 'instagram' => 'salaodamaria'],
            $service->parseLine('https://www.instagram.com/salaodamaria/')
        );
        $this->assertSame('11987654321', $service->parseLine('Doces da Lu	+55 11 98765-4321')['phone']);
        $this->assertSame('67999990003', $service->parseLine('Studio Lash 067999990003')['phone']);
        $this->assertNull($service->parseLine('Só um nome sem contato'));
    }

    public function test_text_copied_from_google_maps_becomes_one_contact_per_business(): void
    {
        $list = <<<'TXT'
Resultados
Barbearia El Camiño Coophasul
Barbearia El Camiño Coophasul
4,9(121)
Barbearia ·  · R. Cotegipe, 369 - Sl 01
Aberto · Fecha 19:00 · (67) 99281-4455

Agendar on-line
ZAYD BARBEARIA
ZAYD BARBEARIA
5,0(42)
Barbearia ·  · R. Gen. Bertoldo Klinger, 468
Aberto · Fecha 19:00
Fenix Barbearia
Fenix Barbearia
4,9(58)
Barbearia · R. Dr. Jaime Ferreira de Vasconcelos, 392
Fechado · Abre 09:00 qui. · (67) 3321-1020
Barbearia Cotegipe
4,8
(48)
Barbearia
R. Cotegipe, 500 - Vila Planalto, Campo Grande - MS, 79009-030
MJCQ+5C Vila Planalto
instagram.com/barbeariacotegipe
(67) 99600-1122
Esta é uma visualização limitada do Google Maps. Ver mais
TXT;

        $parsed = $this->service()->parseText($list);

        $this->assertSame([
            ['name' => 'Barbearia El Camiño Coophasul', 'phone' => '67992814455', 'instagram' => null, 'niche' => 'barbearia', 'city' => null],
            ['name' => 'Fenix Barbearia', 'phone' => '6733211020', 'instagram' => null, 'niche' => 'barbearia', 'city' => null],
            ['name' => 'Barbearia Cotegipe', 'phone' => '67996001122', 'instagram' => 'barbeariacotegipe', 'niche' => 'barbearia', 'city' => 'Campo Grande'],
        ], $parsed['entries']);
        $this->assertSame(['ZAYD BARBEARIA'], $parsed['invalid']);
    }

    public function test_the_instagram_handle_links_to_the_profile(): void
    {
        $seller = $this->seller();
        app(TenantContext::class)->set(null);
        Prospect::create(['user_id' => $seller->id, 'name' => 'Studio Ana', 'instagram' => 'studioana', 'niche' => 'unhas', 'status' => \App\Enums\ProspectStatus::Novo]);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('prospects.0.instagram_profile_url', 'https://www.instagram.com/studioana'));
    }

    public function test_importing_creates_contacts_and_a_demo_page_for_each_and_skips_duplicates(): void
    {
        $seller = $this->seller();
        $this->makeTenant(['slug' => 'cliente', 'phone' => '(67) 97777-0000']);
        app(TenantContext::class)->set(null);

        $this->actingAs($seller)->post('http://localhost/admin/prospeccao/importar', [
            'list' => "nome;telefone;instagram\nsem contato nenhum\nBarbearia do Zé (67) 99999-1234 @barbeariadoze\nBarbearia Dupla 67 99999-1234\nJá Cliente 67 97777-0000\n\n@navalhadeouro",
            'niche' => 'barbearia',
            'city' => 'Campo Grande',
            'create_demo' => true,
        ])->assertRedirect()->assertSessionHas('prospect_import', fn (array $result) => $result['created'] === 2
            && $result['demos'] === 2
            && count($result['duplicates']) === 2
            && $result['invalid'] === ['sem contato nenhum']);

        $prospect = Prospect::where('instagram', 'barbeariadoze')->firstOrFail();
        $demo = $prospect->demo;

        $this->assertSame($seller->id, $prospect->user_id);
        $this->assertSame('Campo Grande', $prospect->city);
        $this->assertSame('barbearia-do-ze', $demo->slug);
        $this->assertTrue($demo->is_demo);
        $this->assertTrue($demo->isProspectDemo());
        $this->assertSame(now()->addDays(ProspectService::DEMO_DAYS)->toDateString(), $demo->demo_expires_on->toDateString());
        $this->assertSame('America/Campo_Grande', $demo->timezone);
        $this->assertSame(0, $demo->users()->count());
        $this->assertSame(5, Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->count());
        $this->assertSame(6, BusinessHour::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->count());
    }

    public function test_a_bakery_demo_sells_products_with_delivery(): void
    {
        $prospect = Prospect::create(['user_id' => $this->admin()->id, 'name' => 'Doces da Lu', 'phone' => '11987654321', 'niche' => 'confeitaria', 'status' => ProspectStatus::Novo]);

        $demo = $this->service()->createDemo($prospect);

        $this->assertSame(TenantMode::Produtos, $demo->mode);
        $this->assertTrue($demo->delivery_enabled);
        $this->assertSame('America/Sao_Paulo', $demo->timezone);
        $this->assertTrue(Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->get()->every(fn (Service $item) => $item->slots === 1));

        $this->get($this->tenantUrl($demo, '/'))
            ->assertOk()
            ->assertSee('og:title', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tenant.demo_page', true));
    }

    public function test_a_lash_designer_demo_offers_eyelash_services(): void
    {
        $prospect = Prospect::create(['user_id' => $this->admin()->id, 'name' => 'Studio Lash', 'phone' => '67999990001', 'niche' => 'cilios', 'status' => ProspectStatus::Novo]);

        $demo = $this->service()->createDemo($prospect);
        $services = Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->orderBy('sort_order')->get();

        $this->assertSame('Extensão de cílios', $demo->segment);
        $this->assertSame(['Extensão fio a fio', 'Volume brasileiro', 'Volume russo', 'Manutenção', 'Lash lifting', 'Remoção'], $services->pluck('name')->all());
        $this->assertSame([4, 4, 5, 3, 3, 1], $services->pluck('slots')->all());
    }

    public function test_a_home_manicure_demo_comes_with_areas_and_home_services(): void
    {
        $prospect = Prospect::create(['user_id' => $this->admin()->id, 'name' => 'Bia Unhas', 'phone' => '67999990001', 'niche' => 'unhas-domicilio', 'status' => ProspectStatus::Novo]);

        $demo = $this->service()->createDemo($prospect);

        $this->assertTrue($demo->usesHomeService());
        $this->assertSame(['Bairros próximos', 'Centro', 'Bairros mais distantes'], \App\Models\ServiceArea::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(0, \App\Models\Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->where('place', '!=', \App\Enums\ServicePlace::Domicilio->value)->count());

        $this->get($this->tenantUrl($demo, '/'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('homeService.areas', 3)->where('services.0.place', \App\Enums\ServicePlace::Domicilio->value));

        $this->assertSame('unhas-domicilio', $this->service()->nicheFromCategory('Manicure a domicílio'));
        $this->assertSame('unhas-domicilio', $this->service()->nicheFromCategory('Atendimento domiciliar de manicure e pedicure'));
        $this->assertSame('unhas', $this->service()->nicheFromCategory('Manicure e pedicure'));

        $this->service()->applyTemplate($demo, \App\Support\DemoTemplates::get('barbearia'));

        $this->assertFalse($demo->refresh()->usesHomeService());
        $this->assertSame(0, \App\Models\ServiceArea::withoutGlobalScope('tenant')->withTrashed()->where('tenant_id', $demo->id)->count());
        $this->assertSame(0, \App\Models\Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->where('place', '!=', \App\Enums\ServicePlace::NoLocal->value)->count());
    }

    public function test_a_tattoo_demo_asks_for_a_quote_and_its_category_is_detected(): void
    {
        $prospect = Prospect::create(['user_id' => $this->admin()->id, 'name' => 'Tinta Viva', 'phone' => '67999990001', 'niche' => 'tatuagem', 'status' => ProspectStatus::Novo]);

        $demo = $this->service()->createDemo($prospect);
        $custom = \App\Models\Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->where('name', 'Tatuagem sob medida')->firstOrFail();

        $this->assertSame(\App\Enums\QuoteForm::Tatuagem, $custom->quote_form);
        $this->assertNull($custom->price);
        $this->assertSame(1, \App\Models\Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->whereNotNull('quote_form')->count());

        $this->get($this->tenantUrl($demo, '/orcamento?servico='.$custom->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('PublicSite/QuoteRequest'));

        $this->assertSame('tatuagem', $this->service()->nicheFromCategory('Estúdio de tatuagem'));
        $this->assertSame('tatuagem', $this->service()->nicheFromCategory('Body piercing'));
        $this->assertSame('tatuagem', $this->service()->nicheFromCategory('Ink Tattoo Studio'));

        $this->service()->applyTemplate($demo, \App\Support\DemoTemplates::get('barbearia'));
        $this->assertSame(0, \App\Models\Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->whereNotNull('quote_form')->count());
    }

    public function test_an_arena_demo_gives_each_court_its_own_agenda_and_another_segment_removes_the_courts(): void
    {
        $prospect = Prospect::create(['user_id' => $this->admin()->id, 'name' => 'Arena Sol', 'phone' => '67999990001', 'niche' => 'arena', 'status' => ProspectStatus::Novo]);

        $demo = $this->service()->createDemo($prospect);

        $this->assertTrue($demo->usesLocations());
        $this->assertSame(['Quadra 1', 'Quadra 2', 'Quadra 3'], \App\Models\Location::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->orderBy('sort_order')->pluck('name')->all());

        $this->get($this->tenantUrl($demo, '/'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('locations', 3));

        $this->service()->applyTemplate($demo, \App\Support\DemoTemplates::get('barbearia'));

        $this->assertFalse($demo->refresh()->usesLocations());
        $this->assertSame(0, \App\Models\Location::withoutGlobalScope('tenant')->withTrashed()->where('tenant_id', $demo->id)->count());
    }

    public function test_every_demo_item_has_a_shared_photo_that_the_owner_can_replace_without_deleting_it(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        foreach (\App\Support\DemoTemplates::all() as $key => $template) {
            foreach ($template['items'] as $item) {
                $this->assertFileExists(resource_path('demo-photos/'.($item[4] ?? 'faltando').'.jpg'), "{$key}: {$item[0]}");
            }
        }

        $prospect = Prospect::create(['user_id' => $this->admin()->id, 'name' => 'Doce Mel', 'phone' => '67999990001', 'niche' => 'confeitaria', 'status' => ProspectStatus::Novo]);
        $demo = $this->service()->createDemo($prospect);
        $service = Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->where('name', 'Bolo de pote')->firstOrFail();

        $this->assertSame('demo-photos/confeitaria-bolo-pote.jpg', $service->image_path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($service->image_path);

        app(\App\Services\ServiceService::class)->delete($service);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('demo-photos/confeitaria-bolo-pote.jpg');
    }

    public function test_each_seller_sees_only_their_own_list_and_the_admin_sees_everyone(): void
    {
        $camila = $this->seller();
        $pedro = $this->seller('pedro@agenda.local');
        $admin = $this->admin();

        $mine = Prospect::create(['user_id' => $camila->id, 'name' => 'Da Camila', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);
        $other = Prospect::create(['user_id' => $pedro->id, 'name' => 'Do Pedro', 'phone' => '67999990002', 'niche' => 'salao', 'status' => ProspectStatus::Novo]);

        $this->actingAs($camila)->get('http://localhost/admin/prospeccao')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Prospects/Index')
                ->has('prospects', 1)
                ->where('prospects.0.name', 'Da Camila'));

        $this->actingAs($camila)->put("http://localhost/admin/prospeccao/{$other->id}", ['status' => ProspectStatus::Respondeu->value])->assertNotFound();
        $this->actingAs($camila)->delete("http://localhost/admin/prospeccao/{$other->id}")->assertNotFound();
        $this->actingAs($camila)->post("http://localhost/admin/prospeccao/{$other->id}/enviada")->assertNotFound();

        $this->actingAs($camila)->post('http://localhost/admin/prospeccao', ['name' => 'Repetido', 'phone' => '(67) 99999-0002', 'niche' => 'barbearia'])
            ->assertSessionHasErrors(['phone' => 'já está na lista de outra pessoa da equipe']);

        $this->actingAs($admin)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('prospects', 2));

        $this->assertNotNull($mine->fresh());
    }

    public function test_business_owners_never_reach_the_prospect_list(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, '/admin/prospeccao'))->assertNotFound();
    }

    public function test_the_ready_message_has_the_name_and_link_and_sending_schedules_the_follow_ups(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00:00'));
        $seller = $this->seller();

        $this->actingAs($seller)->post('http://localhost/admin/prospeccao', [
            'name' => 'Barbearia do Zé',
            'phone' => '(67) 99999-1234',
            'niche' => 'barbearia',
            'create_demo' => true,
        ])->assertRedirect();

        $prospect = Prospect::firstOrFail();
        $url = $prospect->demo->url;

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('queue', 1)
                ->where('queue.0.kind', 'first')
                ->where('queue.0.whatsapp', '5567999991234')
                ->where('queue.0.message', fn ($text) => str_contains($text, 'Camila')
                    && str_contains($text, 'Barbearia do Zé')
                    && str_contains($text, $url)
                    && str_contains($text, 'marcar um corte')
                    && str_ends_with($text, \App\Support\ProspectMessages::OPT_OUT_SENTENCE))
                ->where('metrics.sent_today', 0));

        $this->actingAs($seller)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/enviada")->assertOk();
        $prospect->refresh();
        $this->assertSame(ProspectStatus::Contatado, $prospect->status);
        $this->assertSame('2026-10-08', $prospect->next_follow_up_on->toDateString());

        $this->actingAs($seller)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/enviada")->assertOk();
        $this->assertSame(0, $prospect->fresh()->follow_ups);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('queue', 0)->where('metrics.sent_today', 1));

        $this->travelTo(CarbonImmutable::parse('2026-10-08 09:00:00'));
        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('queue.0.kind', 'follow_up')
                ->where('queue.0.message', fn ($text) => str_contains($text, 'no ar até 19/10') && str_contains($text, '/?origem=prospeccao#planos')));

        $this->actingAs($seller)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/enviada")->assertOk();
        $this->assertSame('2026-10-13', $prospect->fresh()->next_follow_up_on->toDateString());

        $this->travelTo(CarbonImmutable::parse('2026-10-13 09:00:00'));
        $this->actingAs($seller)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/enviada")->assertOk();
        $this->assertNull($prospect->fresh()->next_follow_up_on);
        $this->assertSame(2, $prospect->fresh()->follow_ups);
    }

    public function test_messages_are_saved_per_person_and_the_default_is_not_stored(): void
    {
        $seller = $this->seller();
        $defaults = \App\Support\ProspectMessages::defaults();

        $this->actingAs($seller)->put('http://localhost/admin/prospeccao/mensagens', ['variants' => $defaults])->assertRedirect();
        $this->assertNull($seller->fresh()->prospect_messages);

        $this->actingAs($seller)->put('http://localhost/admin/prospeccao/mensagens', [
            'variants' => [['kind' => 'first', 'channel' => 'any', 'niche' => null, 'text' => 'Olá {negocio}, olha só: {link}']],
        ])->assertRedirect();

        $this->assertSame([['kind' => 'first', 'channel' => 'any', 'niche' => null, 'text' => 'Olá {negocio}, olha só: {link}']], $seller->fresh()->prospect_messages);

        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Salão Bela', 'instagram' => '@salaobela', 'niche' => 'salao', 'status' => ProspectStatus::Novo]);
        $this->service()->createDemo($prospect);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('queue.0.message', 'Olá Salão Bela, olha só: '.$prospect->fresh()->demo->url)
                ->where('queue.0.whatsapp', null)
                ->where('queue.0.instagram_url', 'https://ig.me/m/salaobela'));
    }

    public function test_variations_alternate_between_contacts_and_follow_the_channel_and_the_segment(): void
    {
        $seller = $this->seller();
        $seller->forceFill(['prospect_messages' => [
            ['kind' => 'first', 'channel' => 'whatsapp', 'niche' => null, 'text' => 'Zap A {negocio} {link}'],
            ['kind' => 'first', 'channel' => 'whatsapp', 'niche' => null, 'text' => 'Zap B {negocio} {link}'],
            ['kind' => 'first', 'channel' => 'instagram', 'niche' => null, 'text' => 'Insta {negocio} {exemplo} {link}'],
            ['kind' => 'first', 'channel' => 'any', 'niche' => 'confeitaria', 'text' => 'Doce {negocio} {itens} {sair}'],
        ]])->save();

        $created = collect([
            ['Um', '67999990001', 'barbearia'],
            ['Dois', '67999990002', 'barbearia'],
            ['Doceria', '67999990003', 'confeitaria'],
        ])->map(function (array $row) use ($seller) {
            $prospect = Prospect::create(['user_id' => $seller->id, 'name' => $row[0], 'phone' => $row[1], 'instagram' => strtolower($row[0]), 'niche' => $row[2], 'status' => ProspectStatus::Novo]);
            $this->service()->createDemo($prospect);

            return $prospect->fresh();
        });

        $messages = $this->service()->messages($seller);
        $texts = $created->map(fn (Prospect $prospect) => $this->service()->messageFor($prospect, $seller, $messages, 'whatsapp'));

        $this->assertCount(2, $texts->take(2)->map(fn (string $text) => explode(' ', $text)[1])->unique());
        $this->assertStringStartsWith('Insta Um marcar um corte http', $this->service()->messageFor($created[0], $seller, $messages, 'instagram'));
        $this->assertSame('Doce Doceria produtos '.\App\Support\ProspectMessages::OPT_OUT_SENTENCE, $texts[2]);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('queue', fn ($queue) => collect($queue)->every(fn (array $item) => isset($item['messages']['whatsapp'], $item['messages']['instagram']))));
    }

    public function test_messages_customized_in_the_old_format_keep_working_with_the_default_variations(): void
    {
        $seller = $this->seller();
        $seller->forceFill(['prospect_messages' => ['tested' => 'Testou! {teste}']])->save();

        $variants = $this->service()->messages($seller);

        $this->assertSame([['kind' => 'tested', 'channel' => 'any', 'niche' => null, 'text' => 'Testou! {teste}']], array_values(array_filter($variants, fn (array $variant) => $variant['kind'] === 'tested')));
        $this->assertCount(collect(\App\Support\ProspectMessages::defaults())->where('kind', 'first')->count(), array_filter($variants, fn (array $variant) => $variant['kind'] === 'first'));
    }

    public function test_who_asks_to_stop_leaves_the_queue_and_is_blocked_for_the_whole_team(): void
    {
        $camila = $this->seller();
        $pedro = $this->seller('pedro@agenda.local');
        $prospect = Prospect::create(['user_id' => $camila->id, 'name' => 'Não Quero', 'phone' => '67999990001', 'instagram' => 'naoquero', 'niche' => 'barbearia', 'status' => ProspectStatus::Contatado, 'contacted_at' => now()]);
        $demo = $this->service()->createDemo($prospect);

        $this->actingAs($camila)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['status' => ProspectStatus::NaoContatar->value])->assertRedirect();

        $this->assertSame(ProspectStatus::NaoContatar, $prospect->fresh()->status);
        $this->assertFalse($demo->fresh()->active);
        $this->assertSame(1, \App\Models\ProspectOptOut::count());
        $this->assertDatabaseMissing('prospect_opt_outs', ['phone_hash' => '67999990001']);
        $this->assertFalse($this->service()->isDue($prospect->fresh()));

        $prospect->forceDelete();

        $this->actingAs($pedro)->post('http://localhost/admin/prospeccao/importar', [
            'list' => "Outro Nome (67) 99999-0001\nOutro Insta @NaoQuero\nLivre 67 99999-0009",
            'niche' => 'barbearia',
            'create_demo' => false,
        ])->assertSessionHas('prospect_import', fn (array $result) => $result['created'] === 1
            && count($result['duplicates']) === 2
            && str_contains($result['duplicates'][0], 'pediu para não receber'));

        $this->actingAs($pedro)->post('http://localhost/admin/prospeccao', ['name' => 'De Novo', 'phone' => '(67) 99999-0001', 'niche' => 'barbearia'])
            ->assertSessionHasErrors(['phone' => 'pediu para não receber mensagens do Marcaí']);
    }

    public function test_undoing_the_opt_out_unblocks_and_asking_for_a_page_on_the_site_counts_as_a_new_yes(): void
    {
        $this->admin();
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Mudou de Ideia', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Contatado, 'contacted_at' => now()]);
        $demo = $this->service()->createDemo($prospect);

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['status' => ProspectStatus::NaoContatar->value]);
        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['status' => ProspectStatus::Respondeu->value]);

        $this->assertSame(0, \App\Models\ProspectOptOut::count());
        $this->assertTrue($demo->fresh()->active);

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['status' => ProspectStatus::NaoContatar->value]);
        $this->service()->delete($prospect->fresh());

        $result = $this->service()->requestFromSite(['name' => 'Mudou de Ideia', 'phone' => '(67) 99999-0001', 'niche' => 'barbearia']);

        $this->assertSame('created', $result['status']);
        $this->assertSame(0, \App\Models\ProspectOptOut::count());
    }

    public function test_importing_from_google_maps_takes_each_segment_and_city_from_the_listing(): void
    {
        $seller = $this->seller();
        $list = <<<'TXT'
Arena Sol
4,8(30)
Centro esportivo · R. das Flores, 10
(67) 99111-0001
Studio Bella
5,0(12)
Salão de beleza · Av. Brasil, 20
(67) 99111-0002
Doces da Lu
Confeitaria
R. Sete, 70 - Centro, Coxim - MS, 79400-000
(67) 99111-0003
TXT;

        $this->actingAs($seller)->post('http://localhost/admin/prospeccao/importar', [
            'list' => $list,
            'niche' => 'barbearia',
            'city' => 'Campo Grande',
            'create_demo' => false,
        ])->assertSessionHas('prospect_import', fn (array $result) => $result['created'] === 3 && $result['detected'] === 3);

        $this->assertSame(
            ['Arena Sol' => ['arena', 'Campo Grande'], 'Studio Bella' => ['salao', 'Campo Grande'], 'Doces da Lu' => ['confeitaria', 'Coxim']],
            Prospect::orderBy('id')->get()->mapWithKeys(fn (Prospect $prospect) => [$prospect->name => [$prospect->niche, $prospect->city]])->all()
        );
    }

    public function test_a_contact_without_a_page_waits_out_of_the_queue_when_the_message_needs_the_link(): void
    {
        $seller = $this->seller();
        Prospect::create(['user_id' => $seller->id, 'name' => 'Sem Página', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('queue', 0)->where('prospects.0.message', null));
    }

    public function test_the_page_leaves_after_the_deadline_and_can_be_renewed(): void
    {
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Vence Logo', 'phone' => '67999990001', 'niche' => 'unhas', 'status' => ProspectStatus::Novo]);
        $demo = $this->service()->createDemo($prospect);

        $this->travel(ProspectService::DEMO_DAYS + 1)->days();
        $this->artisan('marcai:demos-vencidas')->assertSuccessful();
        $this->assertFalse($demo->fresh()->active);

        $this->actingAs($seller)->post("http://localhost/admin/prospeccao/{$prospect->id}/renovar")->assertRedirect();
        $this->assertTrue($demo->fresh()->active);
        $this->assertSame(now()->addDays(ProspectService::DEMO_DAYS)->toDateString(), $demo->fresh()->demo_expires_on->toDateString());
    }

    public function test_no_more_pages_than_the_weekly_certificate_budget(): void
    {
        Tenant::factory()->count(ProspectService::NEW_PAGES_PER_WEEK)->create();
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Fora do Limite', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);

        $this->actingAs($seller)->post("http://localhost/admin/prospeccao/{$prospect->id}/pagina")->assertSessionHasErrors('demo');
        $this->assertNull($prospect->fresh()->demo_tenant_id);
    }

    public function test_a_seller_turns_the_demo_into_a_real_client_of_their_own(): void
    {
        $seller = $this->seller();
        $plan = Plan::create(['name' => 'Profissional', 'slug' => 'profissional', 'price' => 149, 'commission' => 20, 'active' => true]);
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Fechou Comigo', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Apresentacao]);
        $demo = $this->service()->createDemo($prospect);

        $this->actingAs($seller)->get("http://localhost/admin/tenants/{$demo->id}/edit")->assertForbidden();

        $this->actingAs($seller)->post("http://localhost/admin/prospeccao/{$prospect->id}/converter", [
            'plan_id' => $plan->id,
            'partner_id' => $this->seller('outro@agenda.local')->partner_id,
            'subscription_status' => SubscriptionStatus::Teste->value,
        ])->assertRedirect("http://localhost/admin/tenants/{$demo->id}/edit");

        $demo->refresh();
        $this->assertFalse($demo->is_demo);
        $this->assertNull($demo->demo_expires_on);
        $this->assertSame($seller->partner_id, $demo->subscription->partner_id);
        $this->assertSame(149.0, (float) $demo->subscription->price);
        $this->assertSame(ProspectStatus::Fechou, $prospect->fresh()->status);

        $this->actingAs($seller)->get("http://localhost/admin/tenants/{$demo->id}/edit")->assertOk();
    }

    public function test_demo_pages_stay_out_of_the_client_list_and_the_new_client_alert_but_a_test_booking_is_announced(): void
    {
        $admin = $this->admin();
        $digest = app(PlatformDigestService::class);
        \App\Models\TelegramNotice::query()->create(['key' => 'ligado']);

        $prospect = Prospect::create(['user_id' => $admin->id, 'name' => 'Barbearia Teste', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Contatado, 'contacted_at' => now()->subMinute()]);
        $demo = $this->service()->createDemo($prospect);

        $this->actingAs($admin)->get('http://localhost/admin/tenants')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('tenants', 0));

        $this->assertSame([], $digest->alerts());

        $service = Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->first();
        \App\Models\Appointment::factory()->create(['tenant_id' => $demo->id, 'service_id' => $service->id]);
        $this->service()->markTested($demo);

        $alerts = $digest->alerts();
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('testou a página de demonstração de Barbearia Teste', $alerts[0]);

        $this->actingAs($admin)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('prospects.0.demo.bookings', 1)
                ->where('prospects.0.demo.tests.0.what', $service->name));
        $this->assertSame([], $digest->alerts());
    }

    public function test_opening_the_demo_page_is_counted_once_per_hour_and_never_for_the_team(): void
    {
        \App\Models\TelegramNotice::query()->create(['key' => 'ligado']);
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Abriu o Link', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Contatado, 'contacted_at' => now()]);
        $demo = $this->service()->createDemo($prospect);
        $browser = ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1'];

        $this->post($this->tenantUrl($demo, '/demonstracao/visita'), [], ['User-Agent' => 'WhatsApp/2.24 i'])->assertNoContent();
        $this->assertSame(0, $prospect->fresh()->demo_views);

        $this->withUnencryptedCookie(\App\Support\TeamDevice::COOKIE, '1')->post($this->tenantUrl($demo, '/demonstracao/visita'), [], $browser)->assertNoContent();
        $this->assertSame(0, $prospect->fresh()->demo_views);
        $this->flushHeaders();
        $this->unencryptedCookies = [];

        $first = $this->post($this->tenantUrl($demo, '/demonstracao/visita'), [], $browser)->assertNoContent();
        $this->withUnencryptedCookie(config('session.cookie'), $first->getCookie(config('session.cookie'), false)->getValue());
        $this->post($this->tenantUrl($demo, '/demonstracao/visita'), [], $browser)->assertNoContent();
        $this->assertSame(1, $prospect->fresh()->demo_views);
        $this->assertNotNull($prospect->fresh()->demo_first_viewed_at);

        $this->travel(61)->minutes();
        $this->post($this->tenantUrl($demo, '/demonstracao/visita'), [], $browser)->assertNoContent();
        $this->assertSame(2, $prospect->fresh()->demo_views);
        app(TenantContext::class)->set(null);

        $alerts = app(PlatformDigestService::class)->alerts();
        $this->assertSame(['Abriu o Link abriu a página de demonstração (contatos de Camila Ferraz). Bom momento para chamar no WhatsApp.'], $alerts);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('prospects.0.views', 2)
                ->has('prospects.0.opens', 2)
                ->where('prospects.0.opens.0.device', \App\Support\UserAgent::describe($browser['User-Agent'])));
    }

    public function test_opens_before_any_contact_do_not_count_and_the_telegram_lists_them_in_one_line(): void
    {
        \App\Models\TelegramNotice::query()->create(['key' => 'ligado']);
        $admin = $this->admin();
        $browser = ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1'];
        $pages = [];

        foreach (['Salão A' => now(), 'Salão B' => now(), 'Salão C' => now(), 'Ainda Sem Contato' => null] as $name => $contacted) {
            $prospect = Prospect::create(['user_id' => $admin->id, 'name' => $name, 'phone' => '6799999000'.count($pages), 'niche' => 'salao', 'status' => $contacted ? ProspectStatus::Contatado : ProspectStatus::Novo, 'contacted_at' => $contacted]);
            $pages[$name] = $this->service()->createDemo($prospect);
        }

        foreach ($pages as $demo) {
            $this->post($this->tenantUrl($demo, '/demonstracao/visita'), [], $browser)->assertNoContent();
            app(TenantContext::class)->set(null);
        }

        $this->assertSame(0, Prospect::where('name', 'Ainda Sem Contato')->first()->demo_views);
        $this->assertSame(['Abriram a página de demonstração: Salão A, Salão B e Salão C. Bom momento para chamar no WhatsApp.'], app(PlatformDigestService::class)->alerts());
    }

    public function test_a_real_client_page_ignores_the_view_ping_and_the_admin_area_marks_the_team_device(): void
    {
        $tenant = $this->makeTenant();
        $this->post($this->tenantUrl($tenant, '/demonstracao/visita'))->assertNoContent();
        app(TenantContext::class)->set(null);

        $this->actingAs($this->seller())->get('http://localhost/admin/prospeccao')
            ->assertCookie(\App\Support\TeamDevice::COOKIE, '1', false);
    }

    public function test_who_already_uses_another_system_gets_the_comparison_message(): void
    {
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Studio Concorrente', 'phone' => '67999990001', 'niche' => 'salao', 'status' => ProspectStatus::Novo]);
        $this->service()->createDemo($prospect);

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['uses_other_system' => true, 'current_system' => 'o Trinks'])->assertRedirect();

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('queue.0.uses_other_system', true)
                ->where('queue.0.message', fn ($text) => str_contains($text, 'Vi que vocês já usam o Trinks')
                    && str_contains($text, '• o cliente agenda sem criar conta, sem senha e sem baixar aplicativo')));

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['uses_other_system' => false])->assertRedirect();
        $this->assertNull($prospect->fresh()->current_system);
    }

    public function test_a_number_without_whatsapp_leaves_the_whatsapp_queue_until_the_phone_changes(): void
    {
        $seller = $this->seller();
        $only = Prospect::create(['user_id' => $seller->id, 'name' => 'Só Telefone', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);
        $both = Prospect::create(['user_id' => $seller->id, 'name' => 'Tem Instagram', 'phone' => '67999990002', 'instagram' => 'teminsta', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);
        $this->service()->createDemo($only);
        $this->service()->createDemo($both);

        foreach ([$only, $both] as $prospect) {
            $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['whatsapp_invalid' => true])->assertRedirect();
        }

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('queue', 1)
                ->where('queue.0.name', 'Tem Instagram')
                ->where('queue.0.whatsapp', null)
                ->where('queue.0.instagram_url', 'https://ig.me/m/teminsta'));

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$only->id}", ['phone' => '(67) 99888-7766'])->assertRedirect();
        $this->assertFalse($only->fresh()->whatsapp_invalid);
    }

    public function test_the_demo_page_shows_what_changes_and_a_button_to_call_the_seller(): void
    {
        $seller = $this->seller();
        $seller->update(['phone' => '(67) 99999-0000']);
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Vê o Quadro', 'phone' => '67999990001', 'niche' => 'confeitaria', 'status' => ProspectStatus::Contatado]);
        $demo = $this->service()->createDemo($prospect);

        $this->get($this->tenantUrl($demo, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tenant.demo.pitch.0', 'o cliente faz o pedido sem criar conta, sem senha e sem baixar aplicativo')
                ->where('tenant.demo.contact_url', fn ($url) => str_starts_with($url, 'https://wa.me/5567999990000?text=')));
        app(TenantContext::class)->set(null);

        $tenant = $this->makeTenant(['slug' => 'real']);
        $this->get($this->tenantUrl($tenant, '/'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tenant.demo', null)->where('tenant.demo_page', false));
    }

    public function test_a_test_booking_turns_the_contact_into_tested_with_a_ready_message(): void
    {
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Testou Mesmo', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Contatado, 'contacted_at' => now()->subDay(), 'last_contact_at' => now()->subDay(), 'next_follow_up_on' => now()->addDays(2)->toDateString()]);
        $demo = $this->service()->createDemo($prospect);
        $service = Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->where('name', 'Barba')->firstOrFail();
        $date = $this->nextWeekday();
        app(TenantContext::class)->set(null);

        $this->post($this->tenantUrl($demo, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $date,
            'start_time' => '10:00',
            'customer_name' => 'Dono Curioso',
            'customer_phone' => '(67) 99999-0001',
        ])->assertRedirect();
        app(TenantContext::class)->set(null);

        $prospect->refresh();
        $this->assertSame(ProspectStatus::Testou, $prospect->status);
        $this->assertSame(today()->toDateString(), $prospect->next_follow_up_on->toDateString());

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('queue.0.kind', 'tested')
                ->where('queue.0.message', fn ($text) => str_contains($text, 'Vi que você testou a página de Testou Mesmo: Barba para '.\Carbon\Carbon::parse($date)->format('d/m/Y').' às 10:00')
                    && str_contains($text, 'Os planos e valores estão aqui: '.ProspectService::plansUrl())));

        $this->actingAs($seller)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/enviada")->assertOk();
        $this->assertSame(ProspectStatus::Testou, $prospect->fresh()->status);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('queue', 0));
    }

    public function test_a_booking_before_the_first_message_is_the_team_testing_and_changes_nothing(): void
    {
        $prospect = Prospect::create(['user_id' => $this->admin()->id, 'name' => 'Ainda Novo', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);
        $demo = $this->service()->createDemo($prospect);

        $this->assertNull($this->service()->markTested($demo));
        $this->assertSame(ProspectStatus::Novo, $prospect->fresh()->status);
        $this->assertNull($prospect->fresh()->tested_at);
    }

    public function test_the_seller_opens_the_agenda_of_their_own_demo_page_and_comes_back_to_the_list(): void
    {
        $seller = $this->seller();
        $other = $this->seller('outra@agenda.local');
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Ver Agenda', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Contatado]);
        $demo = $this->service()->createDemo($prospect);

        $this->actingAs($other)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/agenda")->assertNotFound();

        $url = $this->actingAs($seller)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/agenda")->assertOk()->json('url');
        $this->assertStringStartsWith($demo->url.'/painel/entrar?', $url);

        $forged = str_replace('admin='.$seller->id, 'admin='.$other->id, $url);
        auth()->logout();
        $this->get($forged)->assertForbidden();
        app(TenantContext::class)->set(null);

        $this->get($url)->assertRedirect(route('panel.dashboard'));
        $owner = $demo->users()->firstOrFail();
        $this->assertAuthenticatedAs($owner);
        $this->assertSame($seller->id, session('impersonator')['id']);

        $this->postJson($this->tenantUrl($demo, '/painel/sair-do-cliente'))
            ->assertOk()
            ->assertJsonPath('url', rtrim(config('app.url'), '/').'/admin/prospeccao');

        app(TenantContext::class)->set(null);
        $this->actingAs($seller)->postJson("http://localhost/admin/prospeccao/{$prospect->id}/agenda")->assertOk();
        $this->assertSame(1, $demo->users()->count());
    }

    public function test_a_contact_without_whatsapp_nor_instagram_becomes_invalid_and_comes_back_when_the_phone_is_fixed(): void
    {
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Número Errado', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['whatsapp_invalid' => true, 'status' => ProspectStatus::Novo->value])->assertRedirect();
        $this->assertSame(ProspectStatus::Invalido, $prospect->fresh()->status);

        $this->actingAs($seller)->get('http://localhost/admin/prospeccao')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('prospects', 0)->has('queue', 0));
        $this->actingAs($seller)->get('http://localhost/admin/prospeccao?status='.ProspectStatus::Invalido->value)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('prospects.0.status_label', 'Contato inválido'));

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['phone' => '(67) 99888-7766', 'status' => ProspectStatus::Invalido->value])->assertRedirect();
        $this->assertSame(ProspectStatus::Novo, $prospect->fresh()->status);
        $this->assertFalse($prospect->fresh()->whatsapp_invalid);

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['status' => ProspectStatus::Invalido->value])->assertRedirect();
        $this->assertSame(ProspectStatus::Invalido, $prospect->fresh()->status);
    }

    public function test_removing_a_contact_takes_its_demo_page_down(): void
    {
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Desistiu', 'phone' => '67999990001', 'niche' => 'pet', 'status' => ProspectStatus::Novo]);
        $demo = $this->service()->createDemo($prospect);

        $this->actingAs($seller)->delete("http://localhost/admin/prospeccao/{$prospect->id}")->assertRedirect();

        $this->assertSoftDeleted($prospect);
        $this->assertSoftDeleted($demo);
    }

    public function test_changing_the_niche_rebuilds_the_demo_catalog(): void
    {
        $seller = $this->seller();
        $prospect = Prospect::create(['user_id' => $seller->id, 'name' => 'Muda Tudo', 'phone' => '67999990001', 'niche' => 'barbearia', 'status' => ProspectStatus::Novo]);
        $demo = $this->service()->createDemo($prospect);

        $this->actingAs($seller)->put("http://localhost/admin/prospeccao/{$prospect->id}", ['niche' => 'confeitaria', 'name' => 'Muda Tudo Doces', 'color' => '#EC4899'])->assertRedirect();

        $demo->refresh();
        $this->assertSame(TenantMode::Produtos, $demo->mode);
        $this->assertSame('Muda Tudo Doces', $demo->name);
        $this->assertSame('#EC4899', $demo->primary_color);
        $this->assertTrue(Service::withoutGlobalScope('tenant')->where('tenant_id', $demo->id)->where('name', 'Cento de brigadeiros')->exists());
    }
}
