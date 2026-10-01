<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\User;
use App\Support\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TenantTestCase;

class PhoneNormalizationTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function runNormalization(): void
    {
        (require base_path('database/migrations/2026_01_01_000038_normalize_phone_numbers.php'))->up();
    }

    public function test_the_leading_zero_and_the_carrier_code_are_ignored(): void
    {
        $this->assertSame('67999990003', \App\Support\Phone::normalize('067999990003'));
        $this->assertSame('67999990003', \App\Support\Phone::normalize('(067) 99999-0003'));
        $this->assertSame('67999990003', \App\Support\Phone::normalize('0 15 67 99999-0003'));
        $this->assertSame('6733211020', \App\Support\Phone::normalize('0 21 67 3321-1020'));
        $this->assertSame('67999990002', \App\Support\Phone::normalize('067 9999-0002'));
        $this->assertSame('67999990003', \App\Support\Phone::normalize('0055 67 99999-0003'));
        $this->assertSame('(67) 99999-0003', \App\Support\Phone::format('067999990003'));
    }

    public function test_public_booking_stores_the_ninth_digit(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $this->makeService($tenant)->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(67) 9999-0002',
        ])->assertRedirect();

        $this->assertSame('(67) 99999-0002', Appointment::withoutGlobalScopes()->first()->customer_phone);
    }

    public function test_a_login_phone_gets_the_ninth_digit(): void
    {
        $user = User::factory()->create(['phone' => '(67) 9999-0002']);

        $this->assertSame('67999990002', $user->refresh()->phone);
    }

    public function test_typing_the_old_number_still_logs_in(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Admin,
            'active' => true,
            'phone' => '67999990002',
            'password' => Hash::make('senha-de-teste'),
        ]);

        $this->post('http://localhost/login', [
            'login' => '(67) 9999-0002',
            'password' => 'senha-de-teste',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_old_number_counts_as_the_same_phone_for_uniqueness(): void
    {
        $tenant = $this->makeTenant();
        User::factory()->create(['phone' => '67999990002']);

        $this->actingAs($this->makeOwner($tenant))
            ->post($this->tenantUrl($tenant, '/painel/equipe'), [
                'name' => 'Fulano',
                'phone' => '(67) 9999-0002',
                'password' => 'senha-forte-123',
            ])
            ->assertSessionHasErrors('phone');
    }

    public function test_whatsapp_link_fixes_an_old_number_already_saved(): void
    {
        $tenant = $this->makeTenant();
        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $this->makeService($tenant)->id,
            'customer_phone' => '(67) 99999-0001',
        ]);
        DB::table('appointments')->where('id', $appointment->id)->update(['customer_phone' => '(67) 9999-0002']);

        $this->assertStringStartsWith(
            'https://wa.me/5567999990002?',
            WhatsAppMessage::linkFor($appointment->fresh())
        );
    }

    public function test_the_migration_fixes_saved_mobiles_and_keeps_landlines(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);
        $mobile = Appointment::factory()->create(['tenant_id' => $tenant->id, 'service_id' => $service->id]);
        $landline = Appointment::factory()->create(['tenant_id' => $tenant->id, 'service_id' => $service->id]);
        $removed = Appointment::factory()->create(['tenant_id' => $tenant->id, 'service_id' => $service->id]);
        $removed->delete();

        DB::table('appointments')->where('id', $mobile->id)->update(['customer_phone' => '(67) 9999-0002']);
        DB::table('appointments')->where('id', $landline->id)->update(['customer_phone' => '(11) 3333-1010']);
        DB::table('appointments')->where('id', $removed->id)->update(['customer_phone' => '6799990002']);
        DB::table('tenants')->where('id', $tenant->id)->update(['phone' => '5567999990001']);

        $this->runNormalization();
        $this->runNormalization();

        $this->assertSame('(67) 99999-0002', DB::table('appointments')->where('id', $mobile->id)->value('customer_phone'));
        $this->assertSame('(11) 3333-1010', DB::table('appointments')->where('id', $landline->id)->value('customer_phone'));
        $this->assertSame('(67) 99999-0002', DB::table('appointments')->where('id', $removed->id)->value('customer_phone'));
        $this->assertSame('(67) 99999-0001', DB::table('tenants')->where('id', $tenant->id)->value('phone'));
    }

    public function test_the_migration_fixes_login_phones_and_skips_a_conflict(): void
    {
        $old = User::factory()->create(['phone' => '67999990002']);
        $alone = User::factory()->create(['phone' => '67988887777']);
        $duplicate = User::factory()->create(['phone' => '67999656754']);

        DB::table('users')->where('id', $alone->id)->update(['phone' => '6788887777']);
        DB::table('users')->where('id', $duplicate->id)->update(['phone' => '6799990002']);

        $this->runNormalization();

        $this->assertSame('67988887777', DB::table('users')->where('id', $alone->id)->value('phone'));
        $this->assertSame('67999990002', DB::table('users')->where('id', $old->id)->value('phone'));
        $this->assertSame('6799990002', DB::table('users')->where('id', $duplicate->id)->value('phone'));
    }
}
