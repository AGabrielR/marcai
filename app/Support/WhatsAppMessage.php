<?php

namespace App\Support;

use App\Enums\FulfillmentType;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Models\Customer;
use App\Models\Tenant;
use App\Services\CustomerDeviceService;

class WhatsAppMessage
{
    public const PREVIEW_SHORTCUT = '/atalho/123?v=0&expires=...';

    public const PLACEHOLDERS = [
        '{cliente}' => 'Nome de quem agendou',
        '{negocio}' => 'Nome do seu negócio',
        '{servico}' => 'Serviço agendado',
        '{data}' => 'Data no formato 23/09/2026',
        '{hora}' => 'Horário de início',
        '{local}' => 'Nome da unidade (vazio se não houver)',
        '{codigo}' => 'Código do agendamento',
        '{atalho}' => 'Link pessoal para agendar de novo (vale uma vez, por 30 dias)',
    ];

    public const ORDER_PLACEHOLDERS = [
        '{cliente}' => 'Nome de quem pediu',
        '{negocio}' => 'Nome do seu negócio',
        '{servico}' => 'Itens do pedido, com as quantidades',
        '{recebimento}' => 'Retirada ou entrega, com o endereço',
        '{data}' => 'Data no formato 23/09/2026',
        '{hora}' => 'Início da janela de retirada ou entrega',
        '{local}' => 'Nome da unidade (vazio se não houver)',
        '{codigo}' => 'Código do pedido',
        '{atalho}' => 'Link pessoal para pedir de novo (vale uma vez, por 30 dias)',
    ];

    public static function placeholdersFor(Tenant $tenant): array
    {
        return $tenant->sellsProducts() ? self::ORDER_PLACEHOLDERS : self::PLACEHOLDERS;
    }

    public const SHORTCUT_SENTENCES = [
        'Para marcar de novo com um toque: {atalho}',
        'Para pedir de novo com um toque: {atalho}',
    ];

    public static function defaultTemplate(bool $withLocation = false, bool $forOrders = false): string
    {
        if ($forOrders) {
            return self::legacyTemplate(false, true).' '.self::SHORTCUT_SENTENCES[1];
        }

        return self::legacyTemplate($withLocation).' '.self::SHORTCUT_SENTENCES[0];
    }

    protected static function legacyTemplate(bool $withLocation = false, bool $forOrders = false): string
    {
        if ($forOrders) {
            return 'Olá {cliente}! Passando para lembrar do seu pedido na {negocio}: {servico}. {recebimento}, dia {data} a partir das {hora}. Código {codigo}. Até logo!';
        }

        if ($withLocation) {
            return 'Olá {cliente}! Passando para lembrar do seu horário na {negocio}: {servico}, dia {data} às {hora}, na unidade {local}. Código {codigo}. Até logo!';
        }

        return 'Olá {cliente}! Passando para lembrar do seu horário na {negocio}: {servico}, dia {data} às {hora}. Código {codigo}. Até logo!';
    }

    protected static function withoutEmptyShortcut(string $template, string $shortcut): string
    {
        return $shortcut === '' ? str_replace(self::SHORTCUT_SENTENCES, '', $template) : $template;
    }

    public static function templateFor(Tenant $tenant): string
    {
        return $tenant->whatsapp_template ?: self::defaultTemplate($tenant->usesLocations(), $tenant->sellsProducts());
    }

    public static function isDefault(?string $template): bool
    {
        $template = trim((string) $template);

        return $template === ''
            || in_array($template, [
                self::defaultTemplate(), self::defaultTemplate(true), self::defaultTemplate(false, true),
                self::legacyTemplate(), self::legacyTemplate(true), self::legacyTemplate(false, true),
            ], true);
    }

    public static function render(string $template, array $values): string
    {
        $message = strtr($template, $values);
        $message = preg_replace('/[ \t]{2,}/', ' ', $message);

        return trim($message);
    }

    public static function forAppointment(Appointment $appointment): string
    {
        $tenant = $appointment->relationLoaded('tenant')
            ? $appointment->tenant
            : (app(TenantContext::class)->current() ?: $appointment->tenant);

        if (! $tenant) {
            return '';
        }

        $template = self::templateFor($tenant);
        $shortcut = str_contains($template, '{atalho}')
            ? (app(CustomerDeviceService::class)->linkFor($appointment) ?? '')
            : '';
        $template = self::withoutEmptyShortcut($template, $shortcut);

        if ($appointment->atHome()) {
            $template = str_replace('na unidade {local}', '{local}', $template);

            if (! str_contains($template, '{local}')) {
                $template = str_replace('às {hora}.', 'às {hora}, {local}.', $template);
            }
        }

        return self::render($template, [
            '{atalho}' => $shortcut,
            '{cliente}' => $appointment->customer_name,
            '{negocio}' => $tenant->name,
            '{servico}' => $tenant->sellsProducts() ? self::itemsSummary($appointment) : ($appointment->service?->name ?? ''),
            '{recebimento}' => $tenant->sellsProducts() ? self::fulfillmentSummary($appointment) : '',
            '{data}' => $appointment->scheduled_date->format('d/m/Y'),
            '{hora}' => substr($appointment->start_time, 0, 5),
            '{local}' => $appointment->atHome() ? 'na sua casa ('.\Illuminate\Support\Str::before((string) $appointment->delivery_address, ' · Referência:').')' : ($appointment->location?->name ?? ''),
            '{codigo}' => $appointment->code,
        ]);
    }

    public static function itemsSummary(Appointment $appointment): string
    {
        $items = $appointment->items;

        if ($items->isEmpty()) {
            return $appointment->service?->name ?? '';
        }

        return $items->map(fn ($item) => $item->quantity.'x '.$item->name)->implode(', ');
    }

    public static function fulfillmentSummary(Appointment $appointment): string
    {
        if ($appointment->fulfillment === FulfillmentType::Entrega) {
            return trim('Entrega em '.($appointment->delivery_address ?? ''));
        }

        return $appointment->location ? 'Retirada em '.$appointment->location->name : 'Retirada';
    }

    public static function exampleValues(Tenant $tenant): array
    {
        $catalog = $tenant->services()->where('active', true)->orderBy('id')->limit(2)->pluck('name');
        $location = $tenant->usesLocations()
            ? $tenant->locations()->where('active', true)->orderBy('id')->value('name')
            : null;
        $items = '';
        $fulfillment = '';

        if ($tenant->sellsProducts()) {
            $items = $catalog->isEmpty()
                ? '2x Bolo de pote'
                : $catalog->values()->map(fn ($name, $index) => ($index === 0 ? 2 : 1).'x '.$name)->implode(', ');
            $fulfillment = $tenant->usesDelivery()
                ? 'Entrega em Rua das Flores, 120'
                : ($location ? 'Retirada em '.$location : 'Retirada');
        }

        return [
            '{cliente}' => 'Marina Alves',
            '{negocio}' => $tenant->name,
            '{servico}' => $tenant->sellsProducts() ? $items : ($catalog->first() ?? 'Corte de cabelo'),
            '{recebimento}' => $tenant->sellsProducts() ? $fulfillment : '',
            '{data}' => now($tenant->timezone)->addDays(2)->format('d/m/Y'),
            '{hora}' => '14:00',
            '{local}' => $location ?? '',
            '{codigo}' => 'IA80VEKL',
            '{atalho}' => $tenant->url.self::PREVIEW_SHORTCUT,
        ];
    }

    public static function preview(Tenant $tenant, string $template): string
    {
        return self::render($template, self::exampleValues($tenant));
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        $digits = Phone::normalize($phone) ?? '';

        if (strlen($digits) < 10) {
            return null;
        }

        if (strlen($digits) <= 11) {
            $digits = '55'.$digits;
        }

        return $digits;
    }

    public static function linkFor(Appointment $appointment): ?string
    {
        $phone = self::normalizePhone($appointment->customer_phone);

        if (! $phone) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(self::forAppointment($appointment));
    }

    public static function cancellationMessage(Appointment $appointment, ?string $reason = null): string
    {
        $tenant = $appointment->tenant;
        $motivo = $reason ? " ({$reason})" : '';
        $what = $tenant?->sellsProducts()
            ? 'o seu pedido das '.substr($appointment->start_time, 0, 5)
            : 'o seu horário das '.substr($appointment->start_time, 0, 5);

        return "Oi, {$appointment->customer_name}! Aqui é da {$tenant?->name}. "
            ."Infelizmente vamos estar fechados no dia {$appointment->scheduled_date->format('d/m/Y')}{$motivo}, "
            ."e {$what} precisa ser remarcado. "
            .'Qual outro dia fica bom para você?';
    }

    public static function cancellationLink(Appointment $appointment, ?string $reason = null): ?string
    {
        $phone = self::normalizePhone($appointment->customer_phone);

        if (! $phone) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(self::cancellationMessage($appointment, $reason));
    }

    public static function comebackMessage(Customer $customer, Tenant $tenant): string
    {
        $first = strtok(trim($customer->name), ' ') ?: $customer->name;

        if ($tenant->sellsProducts()) {
            return "Oi, {$first}! Aqui é da {$tenant->name}. Faz um tempinho que você não pede com a gente "
                .'e a gente sentiu sua falta. Quer fazer um pedido? '.$tenant->url;
        }

        return "Oi, {$first}! Aqui é da {$tenant->name}. Faz um tempinho que você não aparece por aqui "
            .'e a gente sentiu sua falta. Quer marcar um horário? '.$tenant->url;
    }

    public static function comebackLink(Customer $customer, Tenant $tenant): ?string
    {
        $phone = self::normalizePhone($customer->contactPhone());

        if (! $phone) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(self::comebackMessage($customer, $tenant));
    }

    public static function rescheduledMessage(Appointment $appointment): string
    {
        $tenant = $appointment->tenant;

        $what = $tenant?->sellsProducts() ? 'Seu pedido' : 'Seu horário';

        return "Oi, {$appointment->customer_name}! Aqui é da {$tenant?->name}. "
            ."{$what} foi remarcado para {$appointment->scheduled_date->format('d/m/Y')} às "
            .substr($appointment->start_time, 0, 5).'. Qualquer coisa é só avisar por aqui.';
    }

    public static function chargeMessage(Appointment $appointment): string
    {
        $tenant = $appointment->tenant;
        $valor = number_format($appointment->amountToCharge(), 2, ',', '.');
        $data = $appointment->scheduled_date->format('d/m/Y');

        return "Oi, {$appointment->customer_name}! Aqui é da {$tenant?->name}. "
            ."Passando para lembrar do pagamento de R$ {$valor} referente ao ".($tenant?->sellsProducts() ? 'pedido' : 'atendimento')." do dia {$data}. "
            .'Consegue acertar por aqui? Qualquer dúvida é só chamar.';
    }

    public static function clubInterestLink(Tenant $tenant, string $planName): ?string
    {
        $phone = self::normalizePhone($tenant->phone);

        if (! $phone) {
            return null;
        }

        $message = "Olá! Vi o {$planName} na página de agendamento da {$tenant->name} e quero saber como assinar.";

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($message);
    }

    public static function clubChargeMessage(ClubCharge $charge): string
    {
        $membership = $charge->membership;
        $customer = $membership?->customer;
        $tenant = Tenant::query()->find($charge->tenant_id);
        $first = strtok(trim((string) $customer?->name), ' ') ?: (string) $customer?->name;
        $valor = number_format((float) $charge->amount, 2, ',', '.');
        $pix = app(\App\Services\OnlinePaymentService::class)->clubChargeLink($charge);

        return "Oi, {$first}! Aqui é da {$tenant?->name}. Passando para lembrar da mensalidade do "
            .($membership?->plan?->name ?? 'assinatura').", de R$ {$valor}, referente "
            .($membership?->plan?->isPackage()
                ? 'ao pacote de '.$membership->plan->uses_per_cycle.' atendimentos que começa em '.$charge->period_start->format('d/m').'. '
                : 'a '.$charge->period_start->format('d/m').' a '.$charge->period_end->format('d/m').'. ')
            .($pix ? "Para pagar pelo Pix agora: {$pix}" : 'Consegue acertar por aqui?').' Qualquer dúvida é só chamar.';
    }

    public static function clubChargeLink(ClubCharge $charge): ?string
    {
        $phone = self::normalizePhone($charge->membership?->customer?->contactPhone());

        if (! $phone) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(self::clubChargeMessage($charge));
    }

    public static function chargeLink(Appointment $appointment): ?string
    {
        $phone = self::normalizePhone($appointment->customer_phone);

        if (! $phone) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(self::chargeMessage($appointment));
    }

    public static function rescheduledLink(Appointment $appointment): ?string
    {
        $phone = self::normalizePhone($appointment->customer_phone);

        if (! $phone) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(self::rescheduledMessage($appointment));
    }
}
