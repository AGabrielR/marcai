<?php

namespace Tests\Feature;

use App\Enums\QuoteForm;
use App\Enums\UserRole;
use App\Models\Professional;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TenantTestCase;

class StaffDepositPixTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function studio(bool $quotes = true): array
    {
        $tenant = $this->makeTenant(['professionals_enabled' => true]);
        $rafa = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rafa', 'active' => true]);
        $bia = Professional::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Bia', 'active' => true, 'pix_key' => 'bia@pix.com']);

        if ($quotes) {
            $this->makeService($tenant, attributes: ['name' => 'Tatuagem', 'price' => null, 'quote_form' => QuoteForm::Tatuagem]);
        }

        $member = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => UserRole::Funcionario,
            'professional_id' => $rafa->id,
            'active' => true,
        ]);

        return [$tenant, $rafa, $bia, $member];
    }

    public function test_the_tattoo_artist_keeps_their_own_key_in_my_account(): void
    {
        [$tenant, $rafa, $bia, $member] = $this->studio();

        $this->actingAs($member)
            ->get($this->tenantUrl($tenant, '/painel/minha-conta'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('depositPix.to_self', false)
                ->where('depositPix.pix_key', null));

        $this->actingAs($member)
            ->put($this->tenantUrl($tenant, '/painel/minha-conta/pix'), ['pix_key' => ' rafa@pix.com ', 'pix_name' => 'Rafael Lima'])
            ->assertSessionHasNoErrors();

        $this->assertSame('rafa@pix.com', $rafa->refresh()->pix_key);
        $this->assertSame('Rafael Lima', $rafa->pix_name);
        $this->assertSame('bia@pix.com', $bia->refresh()->pix_key);
    }

    public function test_the_key_cannot_be_removed_while_the_deposit_goes_to_it(): void
    {
        [$tenant, $rafa, , $member] = $this->studio();
        $rafa->update(['deposit_to_self' => true, 'pix_key' => 'rafa@pix.com']);

        $this->actingAs($member)
            ->put($this->tenantUrl($tenant, '/painel/minha-conta/pix'), ['pix_key' => ''])
            ->assertSessionHasErrors('pix_key');

        $this->assertSame('rafa@pix.com', $rafa->refresh()->pix_key);
    }

    public function test_only_staff_linked_to_a_professional_can_change_it(): void
    {
        [$tenant] = $this->studio();
        $owner = $this->makeOwner($tenant);
        $reception = User::factory()->create(['tenant_id' => $tenant->id, 'role' => UserRole::Funcionario, 'professional_id' => null, 'active' => true]);

        foreach ([$owner, $reception] as $user) {
            $this->actingAs($user)
                ->put($this->tenantUrl($tenant, '/painel/minha-conta/pix'), ['pix_key' => 'x@pix.com'])
                ->assertForbidden();
        }
    }

    public function test_without_quote_services_the_section_does_not_show(): void
    {
        [$tenant, , , $member] = $this->studio(quotes: false);

        $this->actingAs($member)
            ->get($this->tenantUrl($tenant, '/painel/minha-conta'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('depositPix', null));
    }
}
