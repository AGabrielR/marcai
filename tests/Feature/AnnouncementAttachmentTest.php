<?php

namespace Tests\Feature;

use App\Enums\AnnouncementAudience;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\AnnouncementAttachment;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class AnnouncementAttachmentTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AnnouncementAttachment::DISK);
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
    }

    protected function sendToTeam(Tenant $tenant, User $owner, array $attachments, array $data = [])
    {
        return $this->actingAs($owner)->post($this->tenantUrl($tenant, '/painel/comunicados'), array_merge([
            'title' => 'Nova tabela de preços',
            'body' => 'Segue o print.',
            'audience' => AnnouncementAudience::TodaEquipe->value,
            'attachments' => $attachments,
        ], $data));
    }

    protected function scenario(): array
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);
        $owner = $this->makeOwner($tenant);
        $staff = User::factory()->staffOf($tenant)->create();

        $this->sendToTeam($tenant, $owner, [
            UploadedFile::fake()->image('tabela.png', 800, 600),
            UploadedFile::fake()->image('animacao.gif', 200, 200),
        ])->assertSessionHasNoErrors();

        $announcement = Announcement::firstOrFail();

        return [$tenant, $owner, $staff, $announcement, $announcement->attachments()->get()];
    }

    public function test_owner_sends_images_and_they_are_stored_privately(): void
    {
        [, , , $announcement, $attachments] = $this->scenario();

        $this->assertCount(2, $attachments);
        $this->assertSame(['tabela.png', 'animacao.gif'], $attachments->pluck('original_name')->all());
        $this->assertSame(['image/png', 'image/gif'], $attachments->pluck('mime')->all());

        foreach ($attachments as $attachment) {
            $this->assertStringStartsWith("announcements/{$announcement->id}/", $attachment->path);
            Storage::disk(AnnouncementAttachment::DISK)->assertExists($attachment->path);
            Storage::disk('public')->assertMissing($attachment->path);
        }
    }

    public function test_the_recipient_sees_the_images_in_the_inbox_and_opens_them(): void
    {
        [$tenant, , $staff, $announcement, $attachments] = $this->scenario();
        $first = $attachments->first();

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, "/painel/dashboard?comunicado={$announcement->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('inbox.open.attachments', 2)
                ->where('inbox.open.attachments.0.url', "/painel/avisos/{$announcement->id}/anexos/{$first->id}")
                ->where('inbox.items.0.attachments.1.name', 'animacao.gif'));

        $response = $this->actingAs($staff)->get($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}/anexos/{$first->id}"));

        $response->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_nobody_else_opens_the_images(): void
    {
        [$tenant, , , $announcement, $attachments] = $this->scenario();
        $url = "/painel/avisos/{$announcement->id}/anexos/{$attachments->first()->id}";

        $colleague = User::factory()->staffOf($tenant)->create();
        $other = $this->makeTenant(['slug' => 'salao']);
        $otherStaff = User::factory()->staffOf($other)->create();

        $this->actingAs($colleague)->get($this->tenantUrl($tenant, $url))->assertNotFound();

        app(TenantContext::class)->forget();
        $this->actingAs($otherStaff)->get($this->tenantUrl($other, $url))->assertNotFound();

        app(TenantContext::class)->forget();
        $this->actingAs($this->makeOwner($other, ['email' => 'salao@exemplo.com']))
            ->get($this->tenantUrl($other, "/painel/comunicados/{$announcement->id}/anexos/{$attachments->first()->id}"))
            ->assertNotFound();

        app(TenantContext::class)->forget();
        auth()->logout();
        $this->get($this->tenantUrl($tenant, $url))->assertRedirect();
    }

    public function test_an_attachment_id_from_another_announcement_is_refused(): void
    {
        [$tenant, $owner, $staff, $announcement, $attachments] = $this->scenario();

        $this->sendToTeam($tenant, $owner, [UploadedFile::fake()->image('outro.png')], ['title' => 'Outro']);
        $foreign = AnnouncementAttachment::where('original_name', 'outro.png')->firstOrFail();

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}/anexos/{$foreign->id}"))
            ->assertNotFound();
    }

    public function test_the_sender_sees_the_images_on_the_detail(): void
    {
        [$tenant, $owner, , $announcement, $attachments] = $this->scenario();

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, "/painel/comunicados/{$announcement->id}"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('announcement.attachments', 2)
                ->where('announcement.attachments.0.url', "/painel/comunicados/{$announcement->id}/anexos/{$attachments->first()->id}"));

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, "/painel/comunicados/{$announcement->id}/anexos/{$attachments->first()->id}"))
            ->assertOk();

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, '/painel/comunicados'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('announcements.0.attachments_count', 2));
    }

    public function test_platform_images_reach_the_owner_and_stay_away_from_the_seller(): void
    {
        $tenant = $this->makeTenant(['slug' => 'barbearia']);
        $owner = $this->makeOwner($tenant);
        $admin = $this->admin();

        $this->actingAs($admin)->post('http://localhost/admin/comunicados', [
            'title' => 'Novidade',
            'body' => 'Veja o GIF.',
            'audience' => AnnouncementAudience::Donos->value,
            'attachments' => [UploadedFile::fake()->image('novidade.gif')],
        ])->assertSessionHasNoErrors();

        $announcement = Announcement::firstOrFail();
        $attachment = $announcement->attachments()->firstOrFail();

        $this->actingAs($admin)
            ->get("http://localhost/admin/comunicados/{$announcement->id}/anexos/{$attachment->id}")
            ->assertOk();

        $partner = Partner::create(['name' => 'Parceria', 'slug' => 'parceria', 'active' => true]);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => $partner->id, 'active' => true]);

        $this->actingAs($seller)
            ->get("http://localhost/admin/comunicados/{$announcement->id}/anexos/{$attachment->id}")
            ->assertForbidden();

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}/anexos/{$attachment->id}"))
            ->assertOk();
    }

    public function test_only_up_to_four_images_of_the_allowed_types_and_size(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        User::factory()->staffOf($tenant)->create();

        $this->sendToTeam($tenant, $owner, array_map(fn ($i) => UploadedFile::fake()->image("print{$i}.png"), range(1, 5)))
            ->assertSessionHasErrors(['attachments' => 'Anexe no máximo 4 imagens.']);

        $this->sendToTeam($tenant, $owner, [UploadedFile::fake()->create('contrato.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors(['attachments.0' => 'Anexe só imagens: JPG, PNG, WEBP ou GIF.']);

        $this->sendToTeam($tenant, $owner, [UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])
            ->assertSessionHasErrors('attachments.0');

        $this->sendToTeam($tenant, $owner, [UploadedFile::fake()->image('grande.png')->size(5000)])
            ->assertSessionHasErrors(['attachments.0' => 'Cada imagem pode ter até 4 MB.']);

        $this->assertSame(0, Announcement::count());
        $this->assertSame([], Storage::disk(AnnouncementAttachment::DISK)->allFiles());
    }

    public function test_without_images_everything_works_as_before(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        User::factory()->staffOf($tenant)->create();

        $this->sendToTeam($tenant, $owner, [])->assertSessionHasNoErrors();

        $this->assertSame(0, Announcement::firstOrFail()->attachments()->count());
    }

    public function test_a_typed_backslash_n_becomes_a_line_break(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);
        User::factory()->staffOf($tenant)->create();

        $this->sendToTeam($tenant, $owner, [], ['body' => 'Linha um\nLinha dois\r\nLinha três'])->assertSessionHasNoErrors();

        $this->assertSame("Linha um\nLinha dois\nLinha três", Announcement::firstOrFail()->body);
    }

    public function test_a_removed_announcement_takes_the_images_with_it(): void
    {
        [$tenant, $owner, $staff, $announcement, $attachments] = $this->scenario();

        $this->actingAs($owner)->delete($this->tenantUrl($tenant, "/painel/comunicados/{$announcement->id}"));

        $this->actingAs($staff)
            ->get($this->tenantUrl($tenant, "/painel/avisos/{$announcement->id}/anexos/{$attachments->first()->id}"))
            ->assertNotFound();

        Announcement::withTrashed()->whereKey($announcement->id)->update(['deleted_at' => now()->subDays(120)]);

        $this->artisan('marcai:purgar')->assertSuccessful();

        $this->assertDatabaseMissing('announcement_attachments', ['announcement_id' => $announcement->id]);
        Storage::disk(AnnouncementAttachment::DISK)->assertDirectoryEmpty('announcements');
    }

    public function test_purge_clears_images_left_behind_by_a_business_deleted_for_good(): void
    {
        [$tenant, , , $announcement] = $this->scenario();

        $tenant->forceDelete();
        $this->assertDatabaseMissing('announcements', ['id' => $announcement->id]);
        Storage::disk(AnnouncementAttachment::DISK)->assertExists("announcements/{$announcement->id}");

        $this->artisan('marcai:purgar')
            ->expectsOutputToContain('Pastas de anexos de comunicados apagados: 1')
            ->assertSuccessful();

        Storage::disk(AnnouncementAttachment::DISK)->assertMissing("announcements/{$announcement->id}");
    }
}
