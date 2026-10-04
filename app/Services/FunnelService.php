<?php

namespace App\Services;

use App\Enums\FunnelEvent;
use App\Models\FunnelDaily;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class FunnelService
{
    public const SOURCES = [
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'google' => 'Google',
        'whatsapp' => 'WhatsApp',
        'indicacao' => 'Indicação',
        'prospeccao' => 'Prospecção',
        'direto' => 'Direto',
        'outros' => 'Outros',
    ];

    public const PERIODS = [7, 30, 90];

    public const SESSION_KEY = 'funnel_source';

    public const LOGIN_MARK = 'login';

    public function record(FunnelEvent $event, string $source, ?string $sessionKey = null): bool
    {
        try {
            $source = array_key_exists($source, self::SOURCES) ? $source : 'outros';
            $date = $this->today()->toDateString();

            if ($sessionKey !== null && ! Cache::add($this->sessionCacheKey($sessionKey, $event, $date), $source, now()->addDay())) {
                return false;
            }

            DB::table('funnel_daily')->insertOrIgnore([
                'date' => $date,
                'source' => $source,
                'event' => $event->value,
                'count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('funnel_daily')
                ->where('date', $date)
                ->where('source', $source)
                ->where('event', $event->value)
                ->update(['count' => DB::raw('count + 1'), 'updated_at' => now()]);

            return true;
        } catch (Throwable $exception) {
            Log::warning('funil não registrado', ['event' => $event->name, 'error' => $exception->getMessage()]);

            return false;
        }
    }

    public function discountLoginVisit(string $sessionKey): bool
    {
        try {
            $date = $this->today()->toDateString();
            $key = $this->sessionCacheKey($sessionKey, FunnelEvent::Visita, $date);
            $source = Cache::get($key);

            Cache::put($key, self::LOGIN_MARK, now()->addDay());

            if (! is_string($source) || ! array_key_exists($source, self::SOURCES)) {
                return false;
            }

            return DB::table('funnel_daily')
                ->where('date', $date)
                ->where('source', $source)
                ->where('event', FunnelEvent::Visita->value)
                ->where('count', '>', 0)
                ->update(['count' => DB::raw('count - 1'), 'updated_at' => now()]) > 0;
        } catch (Throwable $exception) {
            Log::warning('visita de login não descontada', ['error' => $exception->getMessage()]);

            return false;
        }
    }

    protected function sessionCacheKey(string $sessionKey, FunnelEvent $event, string $date): string
    {
        return 'funnel:'.sha1($sessionKey).":{$event->value}:{$date}";
    }

    public function isSalesTenant(Tenant $tenant): bool
    {
        return $tenant->slug === config('app.sales_slug');
    }

    public function rememberSource(Request $request, Tenant $tenant): void
    {
        $origin = $request->query('origem');

        if (! $this->isSalesTenant($tenant) || ! is_string($origin) || trim($origin) === '') {
            return;
        }

        $request->session()->put(self::SESSION_KEY, $this->normalizeSource($origin));
    }

    public function countDemoBooking(Request $request, Tenant $tenant): void
    {
        if (! $this->isSalesTenant($tenant)) {
            return;
        }

        $this->record(FunnelEvent::ApresentacaoMarcada, $request->session()->get(self::SESSION_KEY, 'direto'));
    }

    public function normalizeSource(?string $origin, ?string $referrer = null): string
    {
        $origin = strtolower(trim((string) $origin));

        if ($origin !== '') {
            $origin = preg_replace('/[^a-z0-9-]/', '', $origin);

            return array_key_exists($origin, self::SOURCES) ? $origin : 'outros';
        }

        $host = strtolower((string) parse_url((string) $referrer, PHP_URL_HOST));

        if ($host === '') {
            return 'direto';
        }

        return match (true) {
            str_contains($host, 'instagram.com') => 'instagram',
            str_contains($host, 'facebook.com') || $host === 'fb.me' => 'facebook',
            (bool) preg_match('/(^|\.)google\./', $host) => 'google',
            $host === 'wa.me' || str_contains($host, 'whatsapp') => 'whatsapp',
            $this->isOwnHost($host) => 'direto',
            default => 'outros',
        };
    }

    public function report(int $days): array
    {
        $days = in_array($days, self::PERIODS, true) ? $days : 30;
        $to = $this->today();
        $from = $to->subDays($days - 1);

        $rows = FunnelDaily::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['date', 'source', 'event', 'count']);

        $totals = $this->sumByEvent($rows);

        $sources = $rows->groupBy('source')
            ->map(fn ($items, string $source) => ['key' => $source, 'label' => self::SOURCES[$source] ?? $source] + $this->sumByEvent($items))
            ->sortByDesc(fn (array $item) => [$item['pages'] + $item['booked'], $item['visits']])
            ->values()
            ->all();

        return [
            'days' => $days,
            'from_label' => BrazilianDate::date($from),
            'to_label' => BrazilianDate::date($to),
            'totals' => $totals,
            'rates' => [
                'click' => $this->rate($totals['demo_clicks'], $totals['visits']),
                'booking' => $this->rate($totals['booked'], $totals['demo_clicks']),
                'overall' => $this->rate($totals['booked'], $totals['visits']),
            ],
            'sources' => $sources,
            'series' => $this->series($rows, $from, $to, $days),
        ];
    }

    protected function series($rows, CarbonImmutable $from, CarbonImmutable $to, int $days): array
    {
        $byDate = $rows->groupBy(fn (FunnelDaily $row) => $row->date->toDateString());
        $step = $days > 31 ? 7 : 1;
        $series = [];

        for ($start = $from; $start->lte($to); $start = $start->addDays($step)) {
            $end = $start->addDays($step - 1)->min($to);
            $items = collect();

            for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                $items = $items->merge($byDate->get($day->toDateString(), collect()));
            }

            $series[] = [
                'date' => $start->toDateString(),
                'label' => $start->format('d/m'),
                'label_full' => $step === 1 ? BrazilianDate::date($start) : BrazilianDate::date($start).' a '.BrazilianDate::date($end),
            ] + $this->sumByEvent($items);
        }

        return $series;
    }

    protected function sumByEvent($rows): array
    {
        $sum = fn (FunnelEvent $event) => (int) $rows->filter(fn ($row) => $row->event === $event)->sum('count');

        return [
            'visits' => $sum(FunnelEvent::Visita),
            'demo_clicks' => $sum(FunnelEvent::CliqueApresentacao),
            'whatsapp_clicks' => $sum(FunnelEvent::CliqueWhatsapp),
            'booked' => $sum(FunnelEvent::ApresentacaoMarcada),
            'pages' => $sum(FunnelEvent::PaginaPedida),
        ];
    }

    protected function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    protected function isOwnHost(string $host): bool
    {
        $central = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $central !== '' && ($host === $central || str_ends_with($host, '.'.$central));
    }

    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone'))->startOfDay();
    }
}
