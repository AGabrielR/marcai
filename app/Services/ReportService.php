<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\BookingChannel;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\ClubCharge;
use App\Models\Customer;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportService
{
    public function weekSummary(Tenant $tenant): array
    {
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $from = $today->subDays(6);
        $previousFrom = $from->subDays(7);
        $previousTo = $from->subDay();

        $instants = fn (CarbonImmutable $start, CarbonImmutable $end) => [
            $start->startOfDay()->setTimezone(config('app.timezone')),
            $end->endOfDay()->setTimezone(config('app.timezone')),
        ];

        $base = fn () => Appointment::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

        $received = fn (CarbonImmutable $start, CarbonImmutable $end) => $base()
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->whereBetween('created_at', $instants($start, $end));

        $revenue = function (CarbonImmutable $start, CarbonImmutable $end) use ($base, $tenant) {
            $concluded = $base()
                ->where('status', AppointmentStatus::Concluido->value)
                ->betweenDates($start->toDateString(), $end->toDateString())
                ->get(['price', 'club_amount']);

            return round($this->due($concluded) + app(ClubService::class)->paidBetween($tenant, $start->toDateString(), $end->toDateString()), 2);
        };

        return [
            'from_label' => BrazilianDate::date($from),
            'to_label' => BrazilianDate::date($today),
            'received' => $received($from, $today)->count(),
            'received_previous' => $received($previousFrom, $previousTo)->count(),
            'via_site' => $received($from, $today)->where('channel', BookingChannel::Site->value)->count(),
            'revenue' => $revenue($from, $today),
            'revenue_previous' => $revenue($previousFrom, $previousTo),
            'new_customers' => Customer::query()->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->whereBetween('created_at', $instants($from, $today))
                ->count(),
            'cancellations' => $base()
                ->where('status', AppointmentStatus::Cancelado->value)
                ->betweenDates($from->toDateString(), $today->toDateString())
                ->count(),
            'top' => $this->topOfWeek($tenant, $from, $today),
        ];
    }

    protected function topOfWeek(Tenant $tenant, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $ids = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->betweenDates($from->toDateString(), $to->toDateString());

        if ($tenant->sellsProducts()) {
            $row = AppointmentItem::query()
                ->whereIn('appointment_id', $ids->select('id'))
                ->selectRaw('name, SUM(quantity) as total')
                ->groupBy('name')
                ->orderByDesc('total')
                ->first();

            return $row ? ['name' => $row->name, 'count' => (int) $row->total] : null;
        }

        $row = $ids->with('service:id,name')
            ->selectRaw('service_id, COUNT(*) as total')
            ->groupBy('service_id')
            ->orderByDesc('total')
            ->first();

        return $row?->service ? ['name' => $row->service->name, 'count' => (int) $row->total] : null;
    }

    public function periods(string $timezone): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        return [
            'daily' => [
                'key' => 'daily',
                'label' => 'Hoje',
                'from' => $today->toDateString(),
                'to' => $today->toDateString(),
                'from_label' => BrazilianDate::date($today),
                'to_label' => BrazilianDate::date($today),
            ],
            'weekly' => [
                'key' => 'weekly',
                'label' => 'Últimos 7 dias',
                'from' => $today->subDays(6)->toDateString(),
                'to' => $today->toDateString(),
                'from_label' => BrazilianDate::date($today->subDays(6)),
                'to_label' => BrazilianDate::date($today),
            ],
            'monthly' => [
                'key' => 'monthly',
                'label' => 'Mês atual',
                'from' => $today->startOfMonth()->toDateString(),
                'to' => $today->endOfMonth()->toDateString(),
                'from_label' => BrazilianDate::date($today->startOfMonth()),
                'to_label' => BrazilianDate::date($today->endOfMonth()),
            ],
        ];
    }

    public const PANEL_PERIODS = [
        'hoje' => 'Hoje',
        '7-dias' => 'Últimos 7 dias',
        'mes' => 'Este mês',
        'mes-passado' => 'Mês passado',
    ];

    public function panelRange(string $timezone, string $key): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $month = $today->startOfMonth();

        [$from, $to, $previousFrom, $previousTo, $previous] = match ($key) {
            'hoje' => [$today, $today, $today->subDay(), $today->subDay(), 'ontem'],
            '7-dias' => [$today->subDays(6), $today, $today->subDays(13), $today->subDays(7), 'os 7 dias anteriores'],
            'mes-passado' => [$month->subMonth(), $month->subDay(), $month->subMonths(2), $month->subMonth()->subDay(), 'o mês anterior'],
            default => [$month, $today, $month->subMonth(), $month->subMonth()->addDays($today->day - 1)->min($month->subDay()), 'os mesmos dias do mês anterior'],
        };

        $until = $key === 'mes' ? $month->endOfMonth()->startOfDay() : $to;

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'previous_from' => $previousFrom->toDateString(),
            'previous_to' => $previousTo->toDateString(),
            'from_label' => BrazilianDate::date($from),
            'to_label' => BrazilianDate::date($to),
            'previous_label' => $previous,
            'until' => $until->toDateString(),
            'until_label' => BrazilianDate::date($until),
        ];
    }

    public function forTenant(Tenant $tenant, string $key = 'mes'): array
    {
        $key = array_key_exists($key, self::PANEL_PERIODS) ? $key : 'mes';
        $range = $this->panelRange($tenant->timezone, $key);
        $base = fn () => Appointment::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);
        $clubs = app(ClubService::class);

        $current = $this->totals($base(), $range['from'], $range['to']);
        $previous = $this->totals($base(), $range['previous_from'], $range['previous_to']);
        $clubPaid = $clubs->paidBetween($tenant, $range['from'], $range['to']);
        $previousClubPaid = $clubs->paidBetween($tenant, $range['previous_from'], $range['previous_to']);

        $series = $range['from'] === $range['until'] ? [] : $this->seriesBetween($base(), $range['from'], $range['until']);

        if ($series !== []) {
            $paidByDay = $clubs->paidByDay($tenant, $range['from'], $range['until']);
            $series = array_map(fn (array $day) => array_merge($day, [
                'revenue' => round($day['revenue'] + (float) ($paidByDay[$day['date']] ?? 0), 2),
            ]), $series);
        }

        $rows = $base()
            ->betweenDates($range['from'], $range['to'])
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->with(['service', 'professional', 'items'])
            ->get();

        $handled = $current['appointments'] + $current['cancellations'];

        return [
            'period' => $key,
            'options' => collect(self::PANEL_PERIODS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'label' => self::PANEL_PERIODS[$key],
        ] + $range + [
            'summary' => [
                'appointments' => $current['appointments'],
                'concluded' => $current['concluded'],
                'cancellations' => $current['cancellations'],
                'cancel_rate' => $handled > 0 ? (int) round($current['cancellations'] / $handled * 100) : 0,
                'revenue' => round($current['revenue'] + $clubPaid, 2),
                'club_revenue' => $clubPaid,
                'expected' => round($this->totals($base(), $range['from'], $range['until'])['expected'] + $clubs->expectedBetween($tenant, $range['from'], $range['until']), 2),
                'average_ticket' => $current['concluded'] > 0 ? round($current['revenue'] / $current['concluded'], 2) : 0.0,
            ],
            'previous' => [
                'appointments' => $previous['appointments'],
                'cancellations' => $previous['cancellations'],
                'revenue' => round($previous['revenue'] + $previousClubPaid, 2),
                'average_ticket' => $previous['concluded'] > 0 ? round($previous['revenue'] / $previous['concluded'], 2) : 0.0,
            ],
            'series' => $series,
            'by_item' => $tenant->sellsProducts() ? $this->byProduct($rows) : $this->groupRows($rows, fn (Appointment $row) => $row->service?->name ?? 'Sem serviço'),
            'by_professional' => $tenant->professionals_enabled
                ? $this->groupRows($rows, fn (Appointment $row) => $row->professional?->name ?? 'Qualquer profissional')
                : [],
            'by_method' => $this->byMethod($tenant, $rows, $range),
        ];
    }

    protected function groupRows(Collection $rows, callable $name): array
    {
        return $rows
            ->groupBy($name)
            ->map(fn (Collection $group, string $label) => [
                'label' => $label,
                'count' => $group->count(),
                'revenue' => $this->due($group->where('status', AppointmentStatus::Concluido)),
            ])
            ->sortByDesc(fn (array $row) => [$row['revenue'], $row['count']])
            ->values()
            ->all();
    }

    protected function byProduct(Collection $rows): array
    {
        return $rows
            ->flatMap(fn (Appointment $row) => $row->items->map(fn (AppointmentItem $item) => [
                'label' => $item->name,
                'count' => (int) $item->quantity,
                'revenue' => $row->status === AppointmentStatus::Concluido ? (float) $item->total : 0.0,
            ]))
            ->groupBy('label')
            ->map(fn (Collection $group, string $label) => [
                'label' => $label,
                'count' => (int) $group->sum('count'),
                'revenue' => round((float) $group->sum('revenue'), 2),
            ])
            ->sortByDesc(fn (array $row) => [$row['revenue'], $row['count']])
            ->values()
            ->all();
    }

    protected function byMethod(Tenant $tenant, Collection $rows, array $range): array
    {
        $appointments = $rows
            ->where('status', AppointmentStatus::Concluido)
            ->filter(fn (Appointment $row) => $row->amountDue() > 0)
            ->map(fn (Appointment $row) => ['label' => $row->payment_method?->label() ?? 'Não informado', 'amount' => $row->amountDue()]);

        $start = CarbonImmutable::parse($range['from'], $tenant->timezone)->startOfDay()->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($range['to'], $tenant->timezone)->endOfDay()->setTimezone(config('app.timezone'));

        $charges = ClubCharge::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end])
            ->get(['amount', 'payment_method'])
            ->map(fn (ClubCharge $charge) => ['label' => $charge->payment_method?->label() ?? 'Não informado', 'amount' => (float) $charge->amount]);

        return $appointments->concat($charges)
            ->groupBy('label')
            ->map(fn (Collection $group, string $label) => [
                'label' => $label,
                'count' => $group->count(),
                'revenue' => round((float) $group->sum('amount'), 2),
            ])
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    public function forPlatform(): array
    {
        $timezone = config('app.timezone');
        $periods = [];

        foreach ($this->periods($timezone) as $key => $period) {
            $periods[$key] = $period + $this->totals(
                $this->platformBase(),
                $period['from'],
                $period['to']
            );
        }

        return [
            'periods' => array_values($periods),
            'daily_series' => $this->dailySeries($this->platformBase(), $timezone),
            'by_tenant' => $this->byTenant($timezone),
        ];
    }

    protected function platformBase()
    {
        return Appointment::query()
            ->withoutGlobalScope('tenant')
            ->whereNotIn('tenant_id', $this->demoTenantIds());
    }

    protected function demoTenantIds(): array
    {
        return Tenant::query()->where('is_demo', true)->pluck('id')->all();
    }

    public function byTenant(string $timezone): array
    {
        $periods = $this->periods($timezone);

        return Tenant::query()
            ->counted()
            ->orderBy('name')
            ->get()
            ->map(function (Tenant $tenant) use ($periods) {
                $base = fn () => Appointment::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'active' => $tenant->active,
                    'primary_color' => $tenant->primary_color,
                    'logo_url' => $tenant->logo_url,
                    'daily' => $this->totals($base(), $periods['daily']['from'], $periods['daily']['to']),
                    'weekly' => $this->totals($base(), $periods['weekly']['from'], $periods['weekly']['to']),
                    'monthly' => $this->totals($base(), $periods['monthly']['from'], $periods['monthly']['to']),
                ];
            })
            ->all();
    }

    protected function totals(Builder $query, string $from, string $to): array
    {
        $rows = (clone $query)
            ->betweenDates($from, $to)
            ->get(['status', 'price', 'club_amount']);

        $cancelled = $rows->where('status', AppointmentStatus::Cancelado);
        $concluded = $rows->where('status', AppointmentStatus::Concluido);
        $booked = $rows->reject(fn ($row) => $row->status === AppointmentStatus::Cancelado);

        return [
            'appointments' => $booked->count(),
            'cancellations' => $cancelled->count(),
            'concluded' => $concluded->count(),
            'revenue' => $this->due($concluded),
            'expected' => $this->due($booked),
        ];
    }

    protected function due(Collection $rows): float
    {
        return round((float) $rows->sum(fn (Appointment $row) => $row->amountDue()), 2);
    }

    protected function dailySeries(Builder $query, string $timezone, int $days = 14): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        return $this->seriesBetween($query, $today->subDays($days - 1)->toDateString(), $today->toDateString());
    }

    protected function seriesBetween(Builder $query, string $fromDate, string $toDate): array
    {
        $from = CarbonImmutable::parse($fromDate);
        $days = $from->diffInDays(CarbonImmutable::parse($toDate)) + 1;

        $rows = (clone $query)
            ->betweenDates($fromDate, $toDate)
            ->get(['scheduled_date', 'status', 'price', 'club_amount']);

        $grouped = $rows->groupBy(fn (Appointment $appointment) => $appointment->scheduled_date->toDateString());

        $series = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $from->addDays($i);
            $items = $grouped->get($day->toDateString(), new Collection());

            $cancelled = $items->where('status', AppointmentStatus::Cancelado);
            $concluded = $items->where('status', AppointmentStatus::Concluido);

            $series[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('d/m'),
                'label_full' => BrazilianDate::date($day),
                'appointments' => $items->count() - $cancelled->count(),
                'cancellations' => $cancelled->count(),
                'revenue' => $this->due($concluded),
            ];
        }

        return $series;
    }
}
