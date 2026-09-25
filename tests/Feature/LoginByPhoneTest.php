<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TenantTestCase;

class LoginByPhoneTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function admin(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => UserRole::Admin,
            'active' => true,
            'password' => Hash::make('senha-de-teste'),
        ], $attributes));
    }

    public function test_the_phone_is_stored_as_digits_only(): void
    {
        $user = $this->admin(['phone' => '(67) 99999-0001']);

        $this->assertSame('67999990001', $user->refresh()->phone);
    }

    public function test_login_by_masked_phone(): void
    {
        $user = $this->admin(['phone' => '(67) 99999-0001']);

        $this->post('http://localhost/login', [
            'login' => '(67) 99999-0001',
            'password' => 'senha-de-teste',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_by_raw_digits(): void
    {
        $user = $this->admin(['phone' => '(67) 99999-0001']);

        $this->post('http://localhost/login', [
            'login' => '67999990001',
            'password' => 'senha-de-teste',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_by_email_still_works(): void
    {
        $user = $this->admin(['email' => 'chefe@exemplo.com.br']);

        $this->post('http://localhost/login', [
            'login' => 'chefe@exemplo.com.br',
            'password' => 'senha-de-teste',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_user_without_email_logs_in_by_phone(): void
    {
        $partner = Partner::create(['name' => 'Maria', 'active' => true]);

        $user = User::factory()->create([
            'role' => UserRole::Vendedor,
            'partner_id' => $partner->id,
            'active' => true,
            'email' => null,
            'phone' => '(11) 98888-7777',
            'password' => Hash::make('senha-de-teste'),
        ]);

        $this->post('http://localhost/login', [
            'login' => '11988887777',
            'password' => 'senha-de-teste',
        ])->assertRedirect(route('admin.sales'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_phone_is_refused(): void
    {
        $this->admin(['phone' => '(67) 99999-0001']);

        $this->post('http://localhost/login', [
            'login' => '(11) 90000-0000',
            'password' => 'senha-de-teste',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_the_owner_can_be_created_with_phone_only(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('http://localhost/admin/tenants', [
                'name' => 'Salao Sem Email',
                'slug' => 'salao-sem-email',
                'mode' => 1,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 30,
                'max_advance_days' => 60,
                'reminder_minutes_before' => 20,
                'active' => true,
                'owner_name' => 'Dona Sem Email',
                'owner_phone' => '(11) 97777-6666',
                'owner_password' => 'senha-forte-123',
            ])
            ->assertRedirect();

        $owner = \App\Models\Tenant::where('slug', 'salao-sem-email')->firstOrFail()
            ->users()->first();

        $this->assertNull($owner->email);
        $this->assertSame('11977776666', $owner->phone);
    }

    public function test_creating_without_email_and_without_phone_is_refused(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('http://localhost/admin/tenants', [
                'name' => 'Salao Sem Nada',
                'slug' => 'salao-sem-nada',
                'mode' => 1,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 30,
                'max_advance_days' => 60,
                'reminder_minutes_before' => 20,
                'active' => true,
                'owner_name' => 'Sem Contato',
                'owner_password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors('owner_email');
    }

    public function test_a_repeated_phone_is_refused(): void
    {
        $admin = $this->admin(['phone' => '(11) 97777-6666']);

        $this->actingAs($admin)
            ->post('http://localhost/admin/tenants', [
                'name' => 'Salao Repetido',
                'slug' => 'salao-repetido',
                'mode' => 1,
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 30,
                'max_advance_days' => 60,
                'reminder_minutes_before' => 20,
                'active' => true,
                'owner_name' => 'Outro',
                'owner_phone' => '(11) 97777-6666',
                'owner_password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors('owner_phone');
    }
}
