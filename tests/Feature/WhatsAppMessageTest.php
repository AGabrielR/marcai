<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Location;
use App\Support\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class WhatsAppMessageTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function makeAppointment(array $tenantAttributes = [], array $attributes = []): Appointment
    {
        $tenant = $this->makeTenant($tenantAttributes);
        $service = $this->makeService($tenant, 1, ['name' => 'Corte Masculino']);

        return Appointment::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'code' => 'ABC12345',
            'customer_name' => 'Marina Alves',
            'customer_phone' => '(11) 98811-2233',
            'scheduled_date' => '2026-09-23',
            'start_time' => '14:00:00',
        ], $attributes))->load(['tenant', 'service', 'location']);
    }

    public function test_default_template_is_used_when_the_tenant_has_none(): void
    {
        $appointment = $this->makeAppointment();
        $message = WhatsAppMessage::forAppointment($appointment);

        $this->assertStringContainsString('Marina Alves', $message);
        $this->assertStringContainsString('Corte Masculino', $message);
        $this->assertStringContainsString('23/09/2026', $message);
        $this->assertStringContainsString('14:00', $message);
        $this->assertStringContainsString('ABC12345', $message);
    }

    public function test_custom_template_replaces_every_placeholder(): void
    {
        $appointment = $this->makeAppointment([
            'name' => 'Barbearia Navalha',
            'whatsapp_template' => '{negocio}|{cliente}|{servico}|{data}|{hora}|{codigo}|{local}',
        ]);

        $this->assertSame(
            'Barbearia Navalha|Marina Alves|Corte Masculino|23/09/2026|14:00|ABC12345|',
            WhatsAppMessage::forAppointment($appointment)
        );
    }

    public function test_location_placeholder_uses_the_unit_name(): void
    {
        $tenant = $this->makeTenant(['locations_enabled' => true, 'whatsapp_template' => 'Unidade: {local}']);
        $service = $this->makeService($tenant);
        $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Unidade Centro']);

        $appointment = Appointment::factory()->create([
            'tenant_id' => $tenant->id,
            'service_id' => $service->id,
            'location_id' => $location->id,
        ])->load(['tenant', 'service', 'location']);

        $this->assertSame('Unidade: Unidade Centro', WhatsAppMessage::forAppointment($appointment));
    }

    public function test_phone_is_normalised_to_the_wa_me_format(): void
    {
        $this->assertSame('5511988112233', WhatsAppMessage::normalizePhone('(11) 98811-2233'));
        $this->assertSame('551133331010', WhatsAppMessage::normalizePhone('11 3333-1010'));
        $this->assertSame('5511988112233', WhatsAppMessage::normalizePhone('+55 11 98811 2233'));
        $this->assertNull(WhatsAppMessage::normalizePhone('1234'));
        $this->assertNull(WhatsAppMessage::normalizePhone(null));
    }

    public function test_link_points_to_wa_me_with_the_encoded_message(): void
    {
        $appointment = $this->makeAppointment(['whatsapp_template' => 'Oi {cliente}!']);

        $this->assertSame(
            'https://wa.me/5511988112233?text=Oi%20Marina%20Alves%21',
            WhatsAppMessage::linkFor($appointment)
        );
    }

    public function test_link_is_null_when_the_phone_is_unusable(): void
    {
        $appointment = $this->makeAppointment([], ['customer_phone' => '123']);

        $this->assertNull(WhatsAppMessage::linkFor($appointment));
    }

    public function test_owner_can_save_a_custom_template(): void
    {
        $tenant = $this->makeTenant();

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, '/painel/configuracoes'), [
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 0,
                'max_advance_days' => 30,
                'reminder_minutes_before' => 20,
                'locations_enabled' => true,
                'whatsapp_template' => 'Bom dia {cliente}, seu horário é {hora}.',
                'timezone' => 'America/Sao_Paulo',
            ])
            ->assertRedirect();

        $tenant = $tenant->fresh();

        $this->assertSame('Bom dia {cliente}, seu horário é {hora}.', $tenant->whatsapp_template);
        $this->assertTrue($tenant->locations_enabled);
    }

    public function test_appointment_payload_exposes_the_whatsapp_link(): void
    {
        $tenant = $this->makeTenant();
        $service = $this->makeService($tenant);

        $this->post($this->tenantUrl($tenant, '/agendar'), [
            'service_id' => $service->id,
            'scheduled_date' => $this->nextWeekday(),
            'start_time' => '10:00',
            'customer_name' => 'Fulano da Silva',
            'customer_phone' => '(11) 99999-0000',
        ])->assertRedirect();

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/agendamentos'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Panel/Appointments/Index')
                ->where('appointments.0.whatsapp_url', fn ($url) => str_starts_with($url, 'https://wa.me/55')));
    }
}
