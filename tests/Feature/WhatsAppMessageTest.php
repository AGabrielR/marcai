<?php

namespace Tests\Feature;

use App\Enums\FulfillmentType;
use App\Enums\TenantMode;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Customer;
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

    public function test_the_owner_customizes_the_other_messages_and_the_default_text_keeps_following_the_default(): void
    {
        $appointment = $this->makeAppointment();
        $tenant = $appointment->tenant;
        $default = \App\Support\WhatsAppTemplates::definitions($tenant)['remarcado']['default'];

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, '/painel/configuracoes'), [
                'slot_interval_minutes' => 30, 'min_notice_minutes' => 0, 'max_advance_days' => 30, 'reminder_minutes_before' => 20,
                'whatsapp_template' => WhatsAppMessage::templateFor($tenant), 'timezone' => 'America/Sao_Paulo',
                'whatsapp_templates' => [
                    'cobranca' => 'Oi {cliente}, ficou {valor} do dia {data}. Pix: 11999999999',
                    'remarcado' => $default,
                    'inventado' => 'não existe',
                ],
            ])
            ->assertSessionHasNoErrors();

        $tenant->refresh();
        $this->assertSame(['cobranca' => 'Oi {cliente}, ficou {valor} do dia {data}. Pix: 11999999999'], $tenant->whatsapp_templates);

        $appointment->forceFill(['price' => 50, 'status' => 3])->save();
        $this->assertSame('Oi Marina Alves, ficou R$ 50,00 do dia 23/09/2026. Pix: 11999999999', WhatsAppMessage::chargeMessage($appointment->refresh()->load('tenant')));
        $this->assertStringContainsString('foi remarcado para 23/09/2026 às 14:00', WhatsAppMessage::rescheduledMessage($appointment));

        $this->actingAs($this->makeOwner($tenant, ['email' => 'dono2@agenda.local']))
            ->get($this->tenantUrl($tenant, '/painel/configuracoes'))
            ->assertInertia(fn ($page) => $page->where('whatsappMessages.2.key', 'cobranca')->where('whatsappMessages.2.text', 'Oi {cliente}, ficou {valor} do dia {data}. Pix: 11999999999'));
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

    protected function makeOrder(array $tenantAttributes = [], array $attributes = []): Appointment
    {
        $tenant = $this->makeTenant(array_merge(['mode' => TenantMode::Produtos, 'delivery_enabled' => true], $tenantAttributes));
        $belga = $this->makeService($tenant, 1, ['name' => 'Cookie Belga', 'price' => 12]);
        $pistache = $this->makeService($tenant, 1, ['name' => 'Cookie Pistache', 'price' => 16]);

        $order = Appointment::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'service_id' => $belga->id,
            'code' => 'PED12345',
            'customer_name' => 'Juliana Alves',
            'customer_phone' => '(11) 98765-4321',
            'scheduled_date' => '2026-09-30',
            'start_time' => '15:00:00',
            'fulfillment' => FulfillmentType::Entrega,
            'delivery_address' => 'Rua das Acácias, 120',
        ], $attributes));

        foreach ([[$belga, 4], [$pistache, 2]] as [$product, $quantity]) {
            AppointmentItem::query()->create([
                'appointment_id' => $order->id,
                'service_id' => $product->id,
                'name' => $product->name,
                'unit_price' => $product->price,
                'quantity' => $quantity,
                'total' => $product->price * $quantity,
            ]);
        }

        return $order->load(['tenant', 'service', 'location', 'items']);
    }

    public function test_an_order_gets_an_order_message_with_items_and_delivery(): void
    {
        $message = WhatsAppMessage::forAppointment($this->makeOrder());

        $this->assertStringContainsString('seu pedido', $message);
        $this->assertStringContainsString('4x Cookie Belga, 2x Cookie Pistache', $message);
        $this->assertStringContainsString('Entrega em Rua das Acácias, 120', $message);
        $this->assertStringContainsString('30/09/2026 a partir das 15:00', $message);
        $this->assertStringNotContainsString('horário', $message);
    }

    public function test_a_pickup_order_names_the_pickup_unit(): void
    {
        $order = $this->makeOrder(['locations_enabled' => true], ['fulfillment' => FulfillmentType::Retirada, 'delivery_address' => null]);
        $location = Location::factory()->create(['tenant_id' => $order->tenant_id, 'name' => 'Ateliê']);
        $order->update(['location_id' => $location->id]);

        $message = WhatsAppMessage::forAppointment($order->fresh()->load(['tenant', 'location', 'items']));

        $this->assertStringContainsString('Retirada em Ateliê, dia 30/09/2026', $message);
    }

    public function test_saving_the_default_text_keeps_following_the_default(): void
    {
        $tenant = $this->makeTenant(['whatsapp_template' => 'Texto antigo {cliente}']);

        $this->actingAs($this->makeOwner($tenant))
            ->put($this->tenantUrl($tenant, '/painel/configuracoes'), [
                'slot_interval_minutes' => 30,
                'min_notice_minutes' => 0,
                'max_advance_days' => 30,
                'reminder_minutes_before' => 20,
                'whatsapp_template' => WhatsAppMessage::defaultTemplate(),
                'timezone' => 'America/Sao_Paulo',
            ])
            ->assertRedirect();

        $this->assertNull($tenant->fresh()->whatsapp_template);
        $this->assertTrue(WhatsAppMessage::isDefault(WhatsAppMessage::defaultTemplate(true)));
        $this->assertFalse(WhatsAppMessage::isDefault('Bom dia {cliente}'));
    }

    public function test_a_shop_that_saved_the_old_service_text_gets_the_order_text(): void
    {
        $order = $this->makeOrder(['whatsapp_template' => WhatsAppMessage::defaultTemplate()]);
        $migration = require database_path('migrations/2026_01_01_000044_reset_default_whatsapp_templates.php');
        $migration->up();

        $message = WhatsAppMessage::forAppointment($order->fresh()->load(['tenant', 'items']));

        $this->assertNull($order->tenant->fresh()->whatsapp_template);
        $this->assertStringContainsString('seu pedido', $message);
    }

    public function test_the_settings_preview_uses_the_shops_own_catalog(): void
    {
        $order = $this->makeOrder();
        $tenant = $order->tenant;

        $this->actingAs($this->makeOwner($tenant))
            ->get($this->tenantUrl($tenant, '/painel/configuracoes'))
            ->assertInertia(fn ($page) => $page
                ->where('whatsappExample.{servico}', '2x Cookie Belga, 1x Cookie Pistache')
                ->where('whatsappExample.{recebimento}', 'Entrega em Rua das Flores, 120')
                ->where('whatsappPlaceholders', fn ($items) => collect($items)->pluck('token')->contains('{recebimento}'))
                ->where('settings.whatsapp_template', WhatsAppMessage::defaultTemplate(false, true))
            );
    }

    public function test_a_service_business_preview_uses_its_first_service_and_no_delivery_token(): void
    {
        $appointment = $this->makeAppointment();

        $this->actingAs($this->makeOwner($appointment->tenant))
            ->get($this->tenantUrl($appointment->tenant, '/painel/configuracoes'))
            ->assertInertia(fn ($page) => $page
                ->where('whatsappExample.{servico}', 'Corte Masculino')
                ->where('whatsappPlaceholders', fn ($items) => ! collect($items)->pluck('token')->contains('{recebimento}'))
            );
    }

    public function test_the_other_ready_messages_speak_about_orders_in_a_shop(): void
    {
        $order = $this->makeOrder(['slug' => 'cookies']);
        $appointment = $this->makeAppointment();
        $customer = Customer::query()->withoutGlobalScopes()->create(['tenant_id' => $order->tenant_id, 'phone' => '11987654321', 'name' => 'Juliana Alves']);

        $this->assertStringContainsString('o seu pedido das 15:00', WhatsAppMessage::cancellationMessage($order));
        $this->assertStringContainsString('Seu pedido foi remarcado', WhatsAppMessage::rescheduledMessage($order));
        $this->assertStringContainsString('Quer fazer um pedido?', WhatsAppMessage::comebackMessage($customer, $order->tenant));
        $this->assertStringContainsString('referente ao pedido', WhatsAppMessage::chargeMessage($order));

        $this->assertStringContainsString('o seu horário das 14:00', WhatsAppMessage::cancellationMessage($appointment));
        $this->assertStringContainsString('referente ao atendimento', WhatsAppMessage::chargeMessage($appointment));
    }

    public function test_the_default_message_carries_the_personal_link_when_there_is_a_customer(): void
    {
        $appointment = $this->makeAppointment();
        $customer = Customer::query()->withoutGlobalScopes()->create(['tenant_id' => $appointment->tenant_id, 'phone' => '11988112233', 'name' => 'Marina Alves']);
        $appointment->update(['customer_id' => $customer->id]);

        $message = WhatsAppMessage::forAppointment($appointment->fresh()->load(['tenant', 'service']));

        $this->assertStringContainsString('Para marcar de novo com um toque: ', $message);
        $this->assertStringContainsString('/atalho/'.$customer->id, $message);
    }

    public function test_without_a_customer_the_link_sentence_disappears_whole(): void
    {
        $message = WhatsAppMessage::forAppointment($this->makeAppointment());

        $this->assertStringNotContainsString('com um toque', $message);
        $this->assertStringEndsWith('Até logo!', $message);
    }

    public function test_the_old_default_without_the_link_still_counts_as_default(): void
    {
        $legacy = 'Olá {cliente}! Passando para lembrar do seu horário na {negocio}: {servico}, dia {data} às {hora}. Código {codigo}. Até logo!';

        $this->assertTrue(WhatsAppMessage::isDefault($legacy));
        $this->assertTrue(WhatsAppMessage::isDefault(WhatsAppMessage::defaultTemplate()));
        $this->assertStringEndsWith('{atalho}', WhatsAppMessage::defaultTemplate(false, true));
    }
}
