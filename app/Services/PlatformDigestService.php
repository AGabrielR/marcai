<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\ClubMembership;
use App\Models\ErrorReport;
use App\Models\SubscriptionChangeRequest;
use App\Models\TelegramNotice;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use App\Support\LoginThrottle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class PlatformDigestService
{
    public const IDLE_DAYS = 7;

    public function __construct(
        protected BillingService $billing,
        protected SubscriptionChangeService $changes,
    ) {}

    protected function timezone(): string
    {
        return config('app.timezone');
    }

    protected function countedIds(): array
    {
        return Tenant::query()->counted()->pluck('id')->all();
    }

    public function summary(?CarbonImmutable $day = null): string
    {
        $day ??= CarbonImmutable::now($this->timezone())->subDay()->startOfDay();
        $from = $day->startOfDay()->setTimezone(config('app.timezone'));
        $to = $day->endOfDay()->setTimezone(config('app.timezone'));
        $ids = $this->countedIds();
        $billing = $this->billing->summary();

        $live = Tenant::query()->counted()->where('active', true)->count();
        $newTenants = Tenant::query()->counted()->whereBetween('created_at', [$from, $to])->orderBy('name')->pluck('name');

        $appointments = fn () => Appointment::query()->withoutGlobalScope('tenant')->whereIn('tenant_id', $ids);
        $created = $appointments()->whereBetween('created_at', [$from, $to])->count();
        $scheduled = $appointments()->whereDate('scheduled_date', $day->toDateString())->get(['status']);
        $concluded = $scheduled->where('status', AppointmentStatus::Concluido)->count();
        $cancelled = $scheduled->where('status', AppointmentStatus::Cancelado)->count();

        $clubs = ClubMembership::query()->withoutGlobalScope('tenant')->whereIn('tenant_id', $ids)->covering();
        $clubCount = (clone $clubs)->count();
        $clubMonthly = (float) (clone $clubs)->sum('price');

        $pending = SubscriptionChangeRequest::query()->pending()->count();
        $errors = ErrorReport::query()->open()->count();
        $prospectsContacted = \App\Models\Prospect::query()->whereBetween('last_contact_at', [$from, $to])->count();
        $prospectsOpen = \App\Models\Prospect::query()->whereIn('status', [\App\Enums\ProspectStatus::Respondeu, \App\Enums\ProspectStatus::Apresentacao])->count();
        $newErrors = ErrorReport::query()->whereBetween('first_seen_at', [$from, $to])->count();

        $lines = [
            'Marcaí · resumo de '.$day->format('d/m'),
            '',
            "Negócios: {$live} no ar, {$billing['active']} pagando, {$billing['trial']} no mês grátis."
                .($newTenants->isNotEmpty() ? ' Novos: '.$newTenants->implode(', ').'.' : ''),
            "Agendamentos e pedidos: {$created} ".($created === 1 ? 'criado' : 'criados')
                ." no dia; na agenda do dia, {$concluded} ".($concluded === 1 ? 'concluído' : 'concluídos')
                ." e {$cancelled} ".($cancelled === 1 ? 'cancelado' : 'cancelados').'.',
            'Receita mensal: '.$this->money($billing['mrr']).' · comissões '.$this->money($billing['commissions']).'.',
            "Assinaturas: {$clubCount} ".($clubCount === 1 ? 'assinatura ativa' : 'assinaturas ativas').', '.$this->money($clubMonthly).' por mês.',
            'Aprovações pendentes: '.$pending.'.',
            "Prospecção: {$prospectsContacted} ".($prospectsContacted === 1 ? 'mensagem enviada' : 'mensagens enviadas')." no dia, {$prospectsOpen} em conversa.",
            "Erros abertos: {$errors}".($newErrors ? " ({$newErrors} ".($newErrors === 1 ? 'novo' : 'novos').' no dia)' : '').'.',
        ];

        return implode("\n", $lines);
    }

    public function alerts(): array
    {
        $lockouts = $this->lockoutAlerts();

        $candidates = [
            ...$this->newTenantAlerts(),
            ...$this->changeRequestAlerts(),
            ...$this->idleAlerts(),
            ...$this->demoTestedAlerts(),
            ...$this->demoViewedAlerts(),
            ...$this->siteRequestAlerts(),
            ...$this->payoutAlerts(),
            ...$this->chargeAlerts(),
        ];

        if (! TelegramNotice::query()->exists()) {
            foreach (array_keys($candidates) as $key) {
                TelegramNotice::query()->create(['key' => $key]);
            }

            return [...$lockouts, 'Alertas de negócio ligados. Daqui em diante aviso cliente novo, pedido de aprovação de vendedor e negócio parado há '.self::IDLE_DAYS.' dias.'];
        }

        $known = TelegramNotice::query()->whereIn('key', array_keys($candidates))->pluck('key')->all();
        $messages = $lockouts;
        $opened = [];
        $overdue = [];

        foreach ($candidates as $key => $message) {
            if (in_array($key, $known, true)) {
                continue;
            }

            TelegramNotice::query()->create(['key' => $key]);

            if (is_array($message) && isset($message['overdue'])) {
                $overdue[] = $message['overdue'];

                continue;
            }

            if (is_array($message)) {
                $opened[$message['owner']][] = $message['name'];

                continue;
            }

            $messages[] = $message;
        }

        foreach ($opened as $owner => $names) {
            $whose = $owner !== '' ? ' (contatos de '.$owner.')' : '';
            $messages[] = count($names) === 1
                ? $names[0].' abriu a página de demonstração'.$whose.'. Bom momento para chamar no WhatsApp.'
                : 'Abriram a página de demonstração'.$whose.': '.$this->listNames($names).'. Bom momento para chamar no WhatsApp.';
        }

        if ($overdue !== []) {
            $messages[] = (count($overdue) === 1 ? 'Mensalidade sem pagamento no vencimento: ' : 'Mensalidades sem pagamento no vencimento: ')
                .implode('; ', $overdue)
                .'. Pague para usar: se não pagou, bloqueie em Clientes (desativar). Se já pagou, marque em Financeiro → Assinaturas.';
        }

        return $messages;
    }

    protected function chargeAlerts(): array
    {
        $service = app(SubscriptionChargeService::class);
        $service->generateCurrent();
        $alerts = [];

        if ($opening = $service->monthOpening()) {
            $alerts[$opening['key']] = $opening['message'];
        }

        foreach ($service->overdue() as $charge) {
            $alerts['charge-due:'.$charge->id] = [
                'overdue' => $charge->tenant?->name.', '.mb_strtolower($service->label($charge)).', '.$service->money((float) $charge->amount)
                    .', venc. '.BrazilianDate::date($charge->due_on),
            ];
        }

        return $alerts;
    }

    protected function lockoutAlerts(): array
    {
        return array_map(
            fn (array $event) => 'Login bloqueado por senha errada: '.$event['login'].' (endereço '.$event['ip'].'), '
                .$event['count'].'ª vez nas últimas 24 horas. Bloqueado por '.$event['minutes'].' min.',
            Cache::pull(LoginThrottle::EVENTS_KEY, []),
        );
    }

    protected function newTenantAlerts(): array
    {
        $alerts = [];

        Tenant::query()
            ->with(['subscription.plan', 'subscription.partner'])
            ->whereNull('demo_expires_on')
            ->where('created_at', '>=', now()->subDays(30))
            ->get()
            ->each(function (Tenant $tenant) use (&$alerts) {
                $subscription = $tenant->subscription;
                $details = array_filter([
                    $subscription?->plan ? 'plano '.$subscription->plan->name : 'sem plano',
                    $subscription?->partner ? 'vendido por '.$subscription->partner->name : 'venda direta',
                    $tenant->is_demo ? 'demonstração' : null,
                ]);

                $alerts['tenant:'.$tenant->id] = 'Novo cliente: '.$tenant->name.' ('.implode(', ', $details).').';
            });

        return $alerts;
    }

    protected function payoutAlerts(): array
    {
        $reminder = app(PayoutService::class)->reminder();

        return $reminder ? [$reminder['key'] => $reminder['message']] : [];
    }

    protected function siteRequestAlerts(): array
    {
        $alerts = [];

        \App\Models\Prospect::query()
            ->with(['user', 'demo'])
            ->where('source', \App\Enums\ProspectSource::Site->value)
            ->where('created_at', '>=', now()->subDays(7))
            ->get()
            ->each(function ($prospect) use (&$alerts) {
                $segment = \App\Support\DemoTemplates::get($prospect->niche)['label'];
                $where = $prospect->city ? ', '.$prospect->city : '';
                $whose = $prospect->user && ! $prospect->user->isAdmin() ? ' (link de '.$prospect->user->name.')' : '';

                $alerts['site-request:'.$prospect->id] = 'Pedido de página grátis pelo site: '.$prospect->name.' ('.$segment.$where.')'.$whose.'. '
                    .($prospect->demo_tenant_id ? 'A página já está no ar e o contato está no topo da fila da Prospecção.' : 'A página não foi criada (limite da semana); o contato está na Prospecção.');
            });

        return $alerts;
    }

    protected function demoViewedAlerts(): array
    {
        $alerts = [];

        \App\Models\Prospect::query()
            ->with(['user', 'demo'])
            ->where('demo_first_viewed_at', '>=', now()->subDays(30))
            ->where('source', '!=', \App\Enums\ProspectSource::Site->value)
            ->get()
            ->filter(fn ($prospect) => $prospect->demo && $prospect->demo->isProspectDemo())
            ->each(function ($prospect) use (&$alerts) {
                $alerts['demo-viewed:'.$prospect->id] = [
                    'name' => $prospect->name,
                    'owner' => $prospect->user && ! $prospect->user->isAdmin() ? $prospect->user->name : '',
                ];
            });

        return $alerts;
    }

    protected function demoTestedAlerts(): array
    {
        $alerts = [];

        \App\Models\Prospect::query()
            ->with(['user', 'demo'])
            ->whereNotNull('tested_at')
            ->whereNotNull('contacted_at')
            ->get()
            ->filter(fn ($prospect) => $prospect->demo && $prospect->demo->isProspectDemo())
            ->each(function ($prospect) use (&$alerts) {
                $count = Appointment::query()->withoutGlobalScope('tenant')
                    ->where('tenant_id', $prospect->demo->id)
                    ->where('created_at', '>=', $prospect->contacted_at)
                    ->count();

                if ($count === 0) {
                    return;
                }

                $alerts['demo-tested:'.$prospect->demo->id] = 'Alguém testou a página de demonstração de '.$prospect->name
                    .' ('.$count.' '.($count === 1 ? 'agendamento ou pedido' : 'agendamentos ou pedidos').').'
                    .($prospect->user && ! $prospect->user->isAdmin() ? ' Contato de '.$prospect->user->name.'.' : '').' Bom momento para chamar no WhatsApp.';
            });

        return $alerts;
    }

    protected function changeRequestAlerts(): array
    {
        $alerts = [];

        foreach ($this->changes->pending() as $request) {
            $described = $this->changes->describe($request);
            $what = collect($described['lines'])
                ->map(fn (array $line) => "{$line['label']}: {$line['from']} → {$line['to']}")
                ->implode('; ');

            $alerts['change:'.$request->id] = 'Aprovação pendente: '.($described['requested_by'] ?? 'um vendedor')
                .' pediu para '.($described['tenant']['name'] ?? 'um cliente').' — '.$what.'. Aprove em Financeiro.';
        }

        return $alerts;
    }

    protected function idleAlerts(): array
    {
        $alerts = [];
        $limit = CarbonImmutable::now($this->timezone())->subDays(self::IDLE_DAYS);

        Tenant::query()
            ->counted()
            ->where('active', true)
            ->where('created_at', '<=', $limit->setTimezone(config('app.timezone')))
            ->get()
            ->each(function (Tenant $tenant) use (&$alerts, $limit) {
                $last = Appointment::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->max('created_at');
                $lastActivity = CarbonImmutable::parse($last ?? $tenant->created_at)->setTimezone($this->timezone());

                if ($lastActivity->greaterThan($limit)) {
                    return;
                }

                $days = (int) $lastActivity->startOfDay()->diffInDays(CarbonImmutable::now($this->timezone())->startOfDay());

                $alerts['idle:'.$tenant->id.':'.$lastActivity->toDateString()] = $tenant->name.' está há '.$days.' dias sem agendamento ou pedido novo'
                    .($last ? ' (o último entrou em '.BrazilianDate::date($lastActivity).')' : ' desde o cadastro').'. Vale uma ligação.';
            });

        return $alerts;
    }

    protected function listNames(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names).' e '.$last;
    }

    protected function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }
}
