<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class ProfilePhotoTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    protected function barbershop(): array
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $marcos = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Marcos', 'active' => true]);

        return [$tenant, $marcos];
    }

    protected function staff(Tenant $tenant, ?Professional $professional = null): User
    {
        return User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => UserRole::Funcionario,
            'professional_id' => $professional?->id,
            'active' => true,
        ]);
    }

    public function test_a_staff_member_linked_to_a_professional_changes_the_photo_the_customers_see(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $this->makeService($tenant);
        $member = $this->staff($tenant, $marcos);

        $this->actingAs($member)
            ->post($this->tenantUrl($tenant, '/painel/minha-conta/foto'), ['photo' => UploadedFile::fake()->image('eu.jpg', 900, 600)])
            ->assertRedirect();

        $marcos->refresh();
        $this->assertNotNull($marcos->photo_path);
        $this->assertNull($member->refresh()->photo_path);
        Storage::disk('public')->assertExists($marcos->photo_path);

        $this->actingAs($member)
            ->get($this->tenantUrl($tenant, '/painel/minha-conta'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user.photo_url', '/storage/'.$marcos->photo_path)
                ->where('auth.user.photo_is_public', true));

        auth()->logout();

        $this->get($this->tenantUrl($tenant))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('PublicSite/Booking')
                ->where('professionals.0.photo_url', '/storage/'.$marcos->photo_path));
    }

    public function test_the_photo_is_cropped_to_a_small_square_without_the_original_metadata(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $member = $this->staff($tenant, $marcos);

        $this->actingAs($member)
            ->post($this->tenantUrl($tenant, '/painel/minha-conta/foto'), ['photo' => UploadedFile::fake()->image('eu.png', 1600, 900)]);

        $stored = Storage::disk('public')->path($marcos->refresh()->photo_path);
        [$width, $height, $type] = getimagesize($stored);

        $this->assertSame(512, $width);
        $this->assertSame(512, $height);
        $this->assertSame(IMAGETYPE_JPEG, $type);
        $this->assertStringEndsWith('.jpg', $marcos->photo_path);
    }

    public function test_reception_and_the_owner_keep_the_photo_on_their_own_login(): void
    {
        [$tenant] = $this->barbershop();
        $reception = $this->staff($tenant);
        $owner = $this->makeOwner($tenant);

        foreach ([$reception, $owner] as $user) {
            $this->actingAs($user)
                ->post($this->tenantUrl($tenant, '/painel/minha-conta/foto'), ['photo' => UploadedFile::fake()->image('eu.jpg', 400, 400)])
                ->assertRedirect();

            $this->assertNotNull($user->refresh()->photo_path);

            $this->actingAs($user)
                ->get($this->tenantUrl($tenant, '/painel/dashboard'))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('auth.user.photo_url', '/storage/'.$user->photo_path)
                    ->where('auth.user.photo_is_public', false));
        }

        $this->assertNull(Professional::withoutGlobalScopes()->first()->photo_path);
    }

    public function test_the_admin_and_the_seller_change_their_photo_too(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true]);
        $partner = Partner::create(['name' => 'Camila', 'active' => true]);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'tenant_id' => null, 'partner_id' => $partner->id, 'active' => true]);

        foreach ([$admin, $seller] as $user) {
            $this->actingAs($user)
                ->post('http://localhost/admin/minha-conta/foto', ['photo' => UploadedFile::fake()->image('eu.png', 300, 300)])
                ->assertRedirect();

            $this->assertNotNull($user->refresh()->photo_path);
        }
    }

    public function test_replacing_or_removing_deletes_the_old_file(): void
    {
        [$tenant] = $this->barbershop();
        $owner = $this->makeOwner($tenant);
        $url = $this->tenantUrl($tenant, '/painel/minha-conta/foto');

        $this->actingAs($owner)->post($url, ['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)]);
        $first = $owner->refresh()->photo_path;

        $this->actingAs($owner)->post($url, ['photo' => UploadedFile::fake()->image('b.jpg', 300, 300)]);
        $second = $owner->refresh()->photo_path;

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->actingAs($owner)->delete($url)->assertRedirect();

        $this->assertNull($owner->refresh()->photo_path);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_only_images_are_accepted(): void
    {
        [$tenant] = $this->barbershop();
        $owner = $this->makeOwner($tenant);
        $svg = UploadedFile::fake()->createWithContent('eu.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/minha-conta/foto'), ['photo' => $svg])
            ->assertSessionHasErrors('photo');

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/minha-conta/foto'), ['photo' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');

        $this->assertNull($owner->refresh()->photo_path);
    }

    public function test_the_owner_sets_the_professional_photo_and_staff_cannot(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $owner = $this->makeOwner($tenant);
        $member = $this->staff($tenant, $marcos);
        $url = $this->tenantUrl($tenant, "/painel/profissionais/{$marcos->id}/foto");

        $this->actingAs($member)
            ->post($url, ['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)])
            ->assertForbidden();

        $this->actingAs($owner)
            ->post($url, ['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)])
            ->assertRedirect();

        $this->assertNotNull($marcos->refresh()->photo_path);

        $this->actingAs($owner)
            ->get($this->tenantUrl($tenant, "/painel/profissionais/{$marcos->id}/editar"))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('professional.photo_url', '/storage/'.$marcos->photo_path)
                ->where('hasLogin', true));

        $this->actingAs($owner)->delete($url)->assertRedirect();
        $this->assertNull($marcos->refresh()->photo_path);
    }

    public function test_the_owner_cannot_touch_the_photo_of_another_business(): void
    {
        [$tenant] = $this->barbershop();
        $other = $this->makeTenant(['slug' => 'outra', 'professionals_enabled' => true]);
        $stranger = Professional::factory()->create(['tenant_id' => $other->id, 'name' => 'Paulo']);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, "/painel/profissionais/{$stranger->id}/foto"), ['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)])
            ->assertNotFound();

        $this->assertNull($stranger->refresh()->photo_path);
    }

    public function test_a_new_professional_can_be_created_with_a_photo(): void
    {
        [$tenant] = $this->barbershop();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/profissionais'), [
                'name' => 'Rodrigo',
                'color' => '#0D9488',
                'active' => '1',
                'photo' => UploadedFile::fake()->image('r.jpg', 500, 700),
            ])
            ->assertRedirect();

        $rodrigo = Professional::withoutGlobalScopes()->where('name', 'Rodrigo')->first();
        $this->assertNotNull($rodrigo->photo_path);
        Storage::disk('public')->assertExists($rodrigo->photo_path);
    }

    public function test_the_purge_removes_photos_nobody_uses(): void
    {
        [$tenant, $marcos] = $this->barbershop();
        $member = $this->staff($tenant, $marcos);

        $this->actingAs($member)
            ->post($this->tenantUrl($tenant, '/painel/minha-conta/foto'), ['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)]);

        Storage::disk('public')->put('profiles/orfa.jpg', 'x');

        Artisan::call('marcai:purgar');

        Storage::disk('public')->assertMissing('profiles/orfa.jpg');
        Storage::disk('public')->assertExists($marcos->refresh()->photo_path);
    }
}
