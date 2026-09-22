<?php

namespace Tests\Feature;

use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class ServiceImageTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Cookie Red Velvet',
            'description' => 'Recheado com cream cheese.',
            'price' => 14,
            'slots' => 1,
            'color' => '#0D9488',
            'active' => true,
            'sort_order' => 0,
        ], $override);
    }

    public function test_a_photo_can_be_uploaded_with_the_product(): void
    {
        Storage::fake('public');

        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/servicos'), $this->payload([
                'image' => UploadedFile::fake()->image('cookie.jpg', 800, 600),
            ]))
            ->assertRedirect();

        $service = Service::firstOrFail();

        $this->assertNotNull($service->image_path);
        Storage::disk('public')->assertExists($service->image_path);
        $this->assertSame('/storage/'.$service->image_path, $service->image_url);
    }

    public function test_a_new_photo_replaces_the_old_file(): void
    {
        Storage::fake('public');

        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/servicos'), $this->payload([
                'image' => UploadedFile::fake()->image('antiga.jpg'),
            ]));

        $service = Service::firstOrFail();
        $old = $service->image_path;

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/servicos/'.$service->id), $this->payload([
                'image' => UploadedFile::fake()->image('nova.jpg'),
            ]))
            ->assertRedirect();

        $service->refresh();

        $this->assertNotSame($old, $service->image_path);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($service->image_path);
    }

    public function test_the_photo_can_be_removed(): void
    {
        Storage::fake('public');

        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/servicos'), $this->payload([
                'image' => UploadedFile::fake()->image('cookie.jpg'),
            ]));

        $service = Service::firstOrFail();
        $path = $service->image_path;

        $this->actingAs($owner)
            ->put($this->tenantUrl($tenant, '/painel/servicos/'.$service->id), $this->payload([
                'remove_image' => true,
            ]))
            ->assertRedirect();

        $this->assertNull($service->refresh()->image_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_pdf_is_not_accepted_as_a_photo(): void
    {
        Storage::fake('public');

        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/servicos'), $this->payload([
                'image' => UploadedFile::fake()->create('catalogo.pdf', 200, 'application/pdf'),
            ]))
            ->assertSessionHasErrors('image');

        $this->assertSame(0, Service::count());
    }

    public function test_deleting_the_product_removes_the_file(): void
    {
        Storage::fake('public');

        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/servicos'), $this->payload([
                'image' => UploadedFile::fake()->image('cookie.jpg'),
            ]));

        $service = Service::firstOrFail();
        $path = $service->image_path;

        $this->actingAs($owner)
            ->delete($this->tenantUrl($tenant, '/painel/servicos/'.$service->id))
            ->assertRedirect();

        Storage::disk('public')->assertMissing($path);
    }

    public function test_the_public_catalog_carries_the_photo(): void
    {
        Storage::fake('public');

        $tenant = $this->makeTenant(['mode' => \App\Enums\TenantMode::Produtos]);
        $owner = $this->makeOwner($tenant);

        $this->actingAs($owner)
            ->post($this->tenantUrl($tenant, '/painel/servicos'), $this->payload([
                'image' => UploadedFile::fake()->image('cookie.jpg'),
            ]));

        $this->get($this->tenantUrl($tenant))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('PublicSite/Order')
                ->where('products.0.image_url', fn ($url) => is_string($url) && str_starts_with($url, '/storage/')));
    }
}
