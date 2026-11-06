<?php

namespace App\Services;

use App\Enums\BookingChannel;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\PushSubscription;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;

class OnboardingService
{
    public function steps(Tenant $tenant, User $user): array
    {
        $products = $tenant->sellsProducts();
        $assistant = app(Assistant\AssistantService::class)->enabled() && $tenant->usesModule('assistant');

        $steps = [
            [
                'key' => 'catalog',
                'label' => $products ? 'Cadastre seus produtos' : 'Cadastre seus serviços',
                'hint' => $assistant
                    ? 'Mande a foto da sua tabela de preços no Assistente com IA, ou cadastre um por um.'
                    : ($products ? 'Com foto e preço: é o cardápio que o cliente vê.' : 'Com preço e duração: é o que o cliente escolhe.'),
                'done' => Service::query()->where('tenant_id', $tenant->id)->active()->exists(),
                'href' => $assistant ? '/painel/assistente' : '/painel/servicos',
            ],
            [
                'key' => 'hours',
                'label' => 'Diga quando você atende',
                'hint' => $products ? 'Os dias e horários em que dá para retirar ou entregar.' : 'Só aparece horário livre dentro do seu expediente.',
                'done' => BusinessHour::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->exists(),
                'href' => '/painel/configuracoes?aba=hours',
            ],
            [
                'key' => 'brand',
                'label' => 'Coloque seu logotipo e suas cores',
                'hint' => 'A sua página fica com a cara do seu negócio.',
                'done' => filled($tenant->logo_path),
                'href' => '/painel/configuracoes?aba=appearance',
            ],
            [
                'key' => 'phone',
                'label' => 'Informe o WhatsApp do negócio',
                'hint' => 'É por ele que o cliente fala com você depois de agendar.',
                'done' => filled($tenant->phone),
                'href' => '/painel/configuracoes?aba=schedule',
            ],
        ];

        if (config('webpush.enabled')) {
            $steps[] = [
                'key' => 'notifications',
                'label' => 'Ative os avisos no celular',
                'hint' => 'Toque no sino, no alto da tela, e permita as notificações.',
                'done' => PushSubscription::query()->where('user_id', $user->id)->exists(),
                'href' => null,
            ];
        }

        $steps[] = [
            'key' => 'share',
            'label' => 'Divulgue o seu link',
            'hint' => 'Na bio do Instagram, no WhatsApp e no balcão, com o cartaz de QR code.',
            'done' => $tenant->link_shared_at !== null,
            'href' => '/painel/divulgar',
        ];

        $steps[] = [
            'key' => 'first',
            'label' => $products ? 'Receba o primeiro pedido pelo link' : 'Receba o primeiro agendamento pelo link',
            'hint' => 'Faça um teste você mesmo: abra o link no celular.',
            'done' => Appointment::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where(fn ($query) => $query
                    ->where('channel', BookingChannel::Site->value)
                    ->orWhereNotNull('customer_device_id'))
                ->exists(),
            'href' => $tenant->url,
        ];

        return $steps;
    }

    public function forPanel(Tenant $tenant, User $user): ?array
    {
        if ($tenant->onboarding_dismissed_at !== null || $user->isStaff()) {
            return null;
        }

        $steps = $this->steps($tenant, $user);
        $done = count(array_filter($steps, fn (array $step) => $step['done']));

        if ($done === count($steps)) {
            return null;
        }

        return [
            'steps' => $steps,
            'done' => $done,
            'total' => count($steps),
        ];
    }

    public function markShared(Tenant $tenant): void
    {
        if ($tenant->link_shared_at === null) {
            $tenant->forceFill(['link_shared_at' => now()])->save();
        }
    }

    public function dismiss(Tenant $tenant): void
    {
        $tenant->forceFill(['onboarding_dismissed_at' => now()])->save();
    }
}
