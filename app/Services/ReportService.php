<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\BookingChannel;
use App\Models\Appointment;
use App\Models\AppointmentItem;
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

    public function forTenant(Tenant $tenant): array
    {
        $periods = [];

        $clubs = app(ClubService::class);

        foreach ($this->periods($tenant->timezone) as $key => $period) {
            $totals = $this->totals(
                Appointment::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id),
                $period['from'],
                $period['to']
            );
            $clubPaid = $clubs->paidBetween($tenant, $period['from'], $period['to']);
            $clubExpected = $clubs->expectedBetween($tenant, $period['from'], $period['to']);

            $periods[$key] = $period + array_merge($totals, [
                'revenue' => round($totals['revenue'] + $clubPaid, 2),
                'expected' => round($totals['expected'] + $clubExpected, 2),
                'club_revenue' => $clubPaid,
            ]);
        }

        $series = $this->dailySeries(
            Appointment::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id),
            $tenant->timezone
        );

        if ($series !== []) {
            $paidByDay = $clubs->paidByDay($tenant, $series[0]['date'], end($series)['date']);

            $series = array_map(fn (array $day) => array_merge($day, [
                'revenue' => round($day['revenue'] + (float) ($paidByDay[$day['date']] ?? 0), 2),
            ]), $series);
        }

        return [
            'periods' => array_values($periods),
            'daily_series' => $series,
        ];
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
        $from = $today->subDays($days - 1);

        $rows = (clone $query)
            ->betweenDates($from->toDateString(), $today->toDateString())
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
