<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class AccountingExportService
{
    public const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public const HISTORY_MONTHS = 12;

    public function periods(Tenant $tenant): array
    {
        $now = CarbonImmutable::now($tenant->timezone)->startOfMonth();
        $months = collect(range(0, self::HISTORY_MONTHS - 1))
            ->map(fn (int $back) => $now->subMonths($back))
            ->map(fn (CarbonImmutable $month) => ['value' => $month->format('Y-m'), 'label' => $this->monthLabel($month), 'monthly' => true]);

        $years = collect([$now->year, $now->year - 1])
            ->map(fn (int $year) => ['value' => (string) $year, 'label' => "Ano de {$year}", 'monthly' => false]);

        return $months->concat($years)->values()->all();
    }

    public function range(string $period): array
    {
        if (preg_match('/^\d{4}$/', $period)) {
            $start = CarbonImmutable::create((int) $period, 1, 1);

            return [$start->toDateString(), $start->endOfYear()->toDateString()];
        }

        $start = CarbonImmutable::createFromFormat('!Y-m', $period);

        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }

    public function entries(Tenant $tenant, string $from, string $to): Collection
    {
        $products = $tenant->sellsProducts();

        $appointments = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('status', AppointmentStatus::Concluido->value)
            ->betweenDates($from, $to)
            ->with(['service', 'items'])
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->get()
            ->filter(fn (Appointment $appointment) => $appointment->amountDue() > 0)
            ->map(fn (Appointment $appointment) => [
                'date' => $appointment->scheduled_date->toDateString(),
                'kind' => $products ? 'Pedido' : 'Atendimento',
                'description' => $appointment->items->isNotEmpty()
                    ? $appointment->items->map(fn ($item) => $item->quantity.'x '.$item->name)->implode(', ')
                    : ($appointment->service?->name ?? 'Atendimento'),
                'amount' => $appointment->amountDue(),
                'method' => $appointment->payment_method?->label(),
                'paid_on' => $appointment->paid_at ? BrazilianDate::date($appointment->paid_at->setTimezone($tenant->timezone)) : null,
                'code' => $appointment->code,
                'subscription' => false,
            ]);

        $start = CarbonImmutable::parse($from, $tenant->timezone)->startOfDay()->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($to, $tenant->timezone)->endOfDay()->setTimezone(config('app.timezone'));

        $charges = ClubCharge::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end])
            ->with('membership.plan')
            ->get()
            ->map(fn (ClubCharge $charge) => [
                'date' => $charge->paid_at->setTimezone($tenant->timezone)->toDateString(),
                'kind' => 'Assinatura',
                'description' => 'Mensalidade'.($charge->membership?->plan ? ' · '.$charge->membership->plan->name : ''),
                'amount' => round((float) $charge->amount, 2),
                'method' => $charge->payment_method?->label(),
                'paid_on' => BrazilianDate::date($charge->paid_at->setTimezone($tenant->timezone)),
                'code' => null,
                'subscription' => true,
            ]);

        return $appointments->concat($charges)->sortBy('date')->values();
    }

    public function csv(Tenant $tenant, string $from, string $to): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Data', 'Tipo', 'Descrição', 'Valor', 'Forma de pagamento', 'Pago em', 'Código'], ';');

        $entries = $this->entries($tenant, $from, $to);

        foreach ($entries as $entry) {
            fputcsv($handle, [
                BrazilianDate::date(CarbonImmutable::parse($entry['date'])),
                $entry['kind'],
                $this->safeCell($entry['description']),
                number_format($entry['amount'], 2, ',', ''),
                $entry['method'] ?? '',
                $entry['paid_on'] ?? '',
                $entry['code'] ?? '',
            ], ';');
        }

        fputcsv($handle, ['', 'Total', '', number_format((float) $entries->sum('amount'), 2, ',', ''), '', '', ''], ';');

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    public function monthly(Tenant $tenant, string $month): array
    {
        [$from, $to] = $this->range($month);
        $entries = $this->entries($tenant, $from, $to);
        $total = round((float) $entries->sum('amount'), 2);
        $products = $tenant->sellsProducts();

        return [
            'month' => $month,
            'month_label' => $this->monthLabel(CarbonImmutable::parse($from)),
            'business' => $tenant->name,
            'sells_products' => $products,
            'services' => $products ? 0.0 : $total,
            'products' => $products ? $total : 0.0,
            'total' => $total,
            'count' => $entries->where('subscription', false)->count(),
            'subscriptions' => round((float) $entries->where('subscription', true)->sum('amount'), 2),
            'by_method' => $entries
                ->groupBy(fn (array $entry) => $entry['method'] ?? 'Sem forma registrada')
                ->map(fn (Collection $rows, string $method) => ['method' => $method, 'amount' => round((float) $rows->sum('amount'), 2), 'count' => $rows->count()])
                ->sortByDesc('amount')
                ->values()
                ->all(),
        ];
    }

    public function filename(Tenant $tenant, string $period): string
    {
        return "marcai-receitas-{$tenant->slug}-{$period}.csv";
    }

    protected function monthLabel(CarbonImmutable $month): string
    {
        return self::MONTHS[$month->month - 1].' de '.$month->year;
    }

    protected function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
