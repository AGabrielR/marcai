<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PhoneValidationTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function payload(array $override = []): array
    {
        $tenant = $override['tenant'];
        unset($override['tenant']);

        return array_merge([
            'service_id' => $this->makeService($tenant)->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(67) 99999-0001',
        ], $override);
    }

    public function test_masked_phone_is_accepted(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/agendar'), $this->payload(['tenant' => $tenant]))
            ->assertRedirect();
    }

    public function test_landline_with_ten_digits_is_accepted(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/agendar'), $this->payload([
            'tenant' => $tenant,
            'customer_phone' => '(11) 3333-1010',
        ]))->assertRedirect();
    }

    public function test_text_instead_of_a_phone_is_rejected(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/agendar'), $this->payload([
            'tenant' => $tenant,
            'customer_phone' => '3.1415926535',
        ]))->assertSessionHasErrors('customer_phone');
    }

    public function test_phone_without_area_code_is_rejected(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/agendar'), $this->payload([
            'tenant' => $tenant,
            'customer_phone' => '99999-0001',
        ]))->assertSessionHasErrors('customer_phone');
    }

    public function test_invalid_area_code_is_rejected(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/agendar'), $this->payload([
            'tenant' => $tenant,
            'customer_phone' => '(05) 99999-0001',
        ]))->assertSessionHasErrors('customer_phone');
    }

    public function test_too_many_digits_is_rejected(): void
    {
        $tenant = $this->makeTenant();

        $this->post($this->tenantUrl($tenant, '/agendar'), $this->payload([
            'tenant' => $tenant,
            'customer_phone' => '(67) 99999-00011234',
        ]))->assertSessionHasErrors('customer_phone');
    }

    public function test_tenant_form_rejects_a_broken_phone(): void
    {
        $admin = \App\Models\User::factory()->create([
            'role' => \App\Enums\UserRole::Admin,
            'active' => true,
        ]);

        $this->actingAs($admin)
            ->post('http://localhost/admin/tenants', [
                'name' => 'Salao Teste',
                'slug' => 'salao-teste',
                'phone' => '3141592653589793',
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'timezone' => 'America/Sao_Paulo',
                'mode' => 1,
                'active' => true,
            ])
            ->assertSessionHasErrors('phone');
    }
}
