<?php

namespace Tests\Feature;

use App\Enums\AnnouncementAudience;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Partner;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\MaterialService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class SellerAreaTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true, 'email' => 'admin@agenda.local']);
    }

    protected function seller(string $email = 'camila@agenda.local', bool $active = true): User
    {
        $partner = Partner::create(['name' => 'Parceira '.$email, 'slug' => \Illuminate\Support\Str::slug($email)]);

        return User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => $partner->id, 'active' => $active, 'email' => $email, 'phone' => null]);
    }

    public function test_a_platform_announcement_for_sellers_reaches_only_active_sellers(): void
    {
        $seller = $this->seller();
        $this->seller('inativo@agenda.local', active: false);
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($this->admin())->post('http://localhost/admin/comunicados', [
            'title' => 'Novidade: clube em encomenda',
            'body' => 'Agora a confeitaria também tem clube.',
            'audience' => AnnouncementAudience::Vendedores->value,
            'highlight' => true,
        ])->assertRedirect();

        $announcement = Announcement::firstOrFail();
        $this->assertSame([$seller->id], $announcement->recipients()->pluck('user_id')->all());

        $this->actingAs($seller)->get('http://localhost/admin/minhas-vendas')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('inbox.unread', 1)
                ->where('inbox.highlight', $announcement->id)
                ->where('inbox.items.0.read_url', "/admin/avisos/{$announcement->id}/lido"));

        $this->actingAs($owner)->get($this->tenantUrl($tenant, '/painel/dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('inbox.unread', 0));
        app(TenantContext::class)->set(null);

        $this->actingAs($seller)->post("http://localhost/admin/avisos/{$announcement->id}/lido")->assertRedirect();
        $this->assertSame(0, app(AnnouncementService::class)->unreadCount($seller));
    }

    public function test_a_seller_cannot_open_an_announcement_that_was_not_for_them(): void
    {
        $seller = $this->seller();
        $tenant = $this->makeTenant();
        $this->makeOwner($tenant);

        $this->actingAs($this->admin())->post('http://localhost/admin/comunicados', [
            'title' => 'Só para donos',
            'body' => 'Texto.',
            'audience' => AnnouncementAudience::Donos->value,
        ])->assertRedirect();

        $id = Announcement::firstOrFail()->id;

        $this->actingAs($seller)->get("http://localhost/admin/avisos/{$id}")->assertNotFound();
        $this->actingAs($seller)->post("http://localhost/admin/avisos/{$id}/lido")->assertNotFound();
    }

    public function test_sellers_and_the_admin_download_materials_and_open_the_guides(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('materiais/Marcai-Agendamentos.pdf', '%PDF-1.4 apresentacao');
        Storage::disk('local')->put('materiais/Marcai-Agendamentos.pptx', 'pptx');
        Storage::disk('local')->put('materiais/Marcai-Planos.pdf', '%PDF-1.4 planos');
        $seller = $this->seller();

        $this->actingAs($seller)->get('http://localhost/admin/materiais')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Materials')
                ->has('materials', 4)
                ->where('materials.0.key', 'guia-servicos')
                ->where('materials.0.link', 'http://localhost/guia/servicos')
                ->where('materials.0.public_url', 'http://localhost/guia/servicos')
                ->where('materials.1.key', 'guia-pedidos')
                ->where('materials.2.key', 'guia-vendedor')
                ->where('materials.2.link', 'http://localhost/admin/guia-do-vendedor')
                ->where('materials.2.public_url', null)
                ->where('materials.3.key', 'apresentacao-agendamentos')
                ->where('materials.3.public_url', null)
                ->has('materials.3.files', 2));

        $this->actingAs($seller)->get('http://localhost/admin/materiais/apresentacao-agendamentos/pptx')->assertOk()->assertDownload('Marcai-Agendamentos.pptx');
        $this->actingAs($this->admin())->get('http://localhost/admin/materiais/apresentacao-agendamentos/pdf')->assertOk();
        $this->actingAs($seller)->get('http://localhost/admin/materiais/planos/pdf')->assertNotFound();

        auth()->logout();
        $this->get('http://localhost/admin/materiais/apresentacao-agendamentos/pdf')->assertRedirect();
        $this->get('http://localhost/materiais/planos')->assertNotFound();
        $this->get('http://localhost/materiais/cartilha-vendedor')->assertNotFound();
    }

    public function test_business_owners_never_reach_the_materials(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))->get($this->tenantUrl($tenant, '/admin/materiais'))->assertNotFound();
        $this->get($this->tenantUrl($tenant, '/materiais/conheca-agendamentos'))->assertNotFound();
    }
}
