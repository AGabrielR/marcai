<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\PromotionDiscountType;
use App\Enums\PromotionWindow;
use App\Models\Appointment;
use App\Models\Promotion;
use App\Models\Service;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromotionService
{
    public const INVALID_COUPON = 'Cupom inválido ou fora do período.';

    public function getAll(): Collection
    {
        return Promotion::query()
            ->with('services:id,name')
            ->orderByDesc('active')
            ->orderByDesc('starts_on')
            ->get();
    }

    public function findOrFail(int $id): Promotion
    {
        return Promotion::query()->findOrFail($id);
    }

    public function create(array $data): Promotion
    {
        $serviceIds = $this->pullServiceIds($data);

        return DB::transaction(function () use ($data, $serviceIds) {
            $promotion = Promotion::create($data);
            $promotion->services()->sync($serviceIds);

            return $promotion->load('services');
        });
    }

    public function update(Promotion $promotion, array $data): Promotion
    {
        $serviceIds = array_key_exists('service_ids', $data) ? $this->pullServiceIds($data) : null;

        DB::transaction(function () use ($promotion, $data, $serviceIds) {
            $promotion->update($data);

            if ($serviceIds !== null) {
                $promotion->services()->sync($serviceIds);
            }
        });

        return $promotion->refresh()->load('services');
    }

    public function delete(Promotion $promotion): void
    {
        $promotion->delete();
    }

    public function toggleActive(Promotion $promotion): Promotion
    {
        $promotion->update(['active' => ! $promotion->active]);

        return $promotion->refresh();
    }

    protected function pullServiceIds(array &$data): array
    {
        $ids = array_map('intval', $data['service_ids'] ?? []);
        unset($data['service_ids']);

        return Service::query()->whereIn('id', $ids)->pluck('id')->all();
    }

    public function normalizeCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
    }

    public function used(Promotion $promotion, ?int $exceptAppointmentId = null): int
    {
        return Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('promotion_id', $promotion->id)
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->when($exceptAppointmentId, fn ($query) => $query->whereKeyNot($exceptAppointmentId))
            ->count();
    }

    public function inWindow(Promotion $promotion, CarbonImmutable $today, string $scheduledDate): bool
    {
        $day = $promotion->applies_by === PromotionWindow::Agendamento ? $today->toDateString() : $scheduledDate;

        return $day >= $promotion->starts_on->toDateString() && $day <= $promotion->ends_on->toDateString();
    }

    public function eligibleBase(Promotion $promotion, array $lines): float
    {
        $ids = $promotion->relationLoaded('services') ? $promotion->services->pluck('id')->all() : $promotion->services()->pluck('services.id')->all();

        return round(array_sum(array_map(
            fn (array $line) => ($ids === [] || in_array((int) $line['service_id'], $ids, true)) ? (float) $line['total'] : 0.0,
            $lines
        )), 2);
    }

    public function discountFor(Promotion $promotion, float $base): float
    {
        if ($base <= 0) {
            return 0.0;
        }

        $discount = $promotion->discount_type === PromotionDiscountType::Percentual
            ? $base * (float) $promotion->discount_value / 100
            : (float) $promotion->discount_value;

        return round(min($discount, $base), 2);
    }

    public function best(Tenant $tenant, array $lines, string $scheduledDate, ?string $code = null, bool $lock = false): ?array
    {
        if (! $tenant->usesModule('promotions')) {
            return null;
        }

        $code = $this->normalizeCode($code);
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $lines = array_values(array_filter($lines, fn (array $line) => $line['total'] !== null && (float) $line['total'] > 0));

        $promotions = Promotion::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->where(fn ($query) => $query->whereNull('code')->when($code, fn ($inner) => $inner->orWhere('code', $code)))
            ->with(['services' => fn ($query) => $query->withoutGlobalScope('tenant')->select('services.id')])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        $best = null;

        foreach ($promotions as $promotion) {
            if (! $this->inWindow($promotion, $today, $scheduledDate)) {
                continue;
            }

            if ($promotion->max_uses !== null && $this->used($promotion) >= $promotion->max_uses) {
                continue;
            }

            $discount = $this->discountFor($promotion, $this->eligibleBase($promotion, $lines));

            if ($discount > 0 && (! $best || $discount > $best['discount'])) {
                $best = ['promotion' => $promotion, 'discount' => $discount];
            }
        }

        return $best;
    }

    public function apply(Tenant $tenant, array $lines, string $scheduledDate, ?string $code = null): ?array
    {
        if (! $tenant->usesModule('promotions')) {
            return null;
        }

        $code = $this->normalizeCode($code);

        if ($code && ! $this->couponDeal($tenant, $lines, $scheduledDate, $code)) {
            throw ValidationException::withMessages(['coupon' => self::INVALID_COUPON]);
        }

        return $this->best($tenant, $lines, $scheduledDate, $code, lock: true);
    }

    protected function couponDeal(Tenant $tenant, array $lines, string $scheduledDate, string $code): ?array
    {
        $promotion = Promotion::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->where('code', $code)
            ->first();

        if (! $promotion) {
            return null;
        }

        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        if (! $this->inWindow($promotion, $today, $scheduledDate)
            || ($promotion->max_uses !== null && $this->used($promotion) >= $promotion->max_uses)) {
            return null;
        }

        $discount = $this->discountFor($promotion, $this->eligibleBase($promotion, $lines));

        return $discount > 0 ? ['promotion' => $promotion, 'discount' => $discount] : null;
    }

    public function quote(Tenant $tenant, array $lines, string $scheduledDate, ?string $code = null): array
    {
        if (! $tenant->usesModule('promotions')) {
            return ['promotion' => null, 'discount' => 0.0, 'code_valid' => null, 'message' => null];
        }

        $code = $this->normalizeCode($code);
        $deal = $this->best($tenant, $lines, $scheduledDate, $code);
        $codeValid = $code === null ? null : (bool) $this->couponDeal($tenant, $lines, $scheduledDate, $code);

        return [
            'promotion' => $deal ? $deal['promotion']->name : null,
            'discount' => $deal['discount'] ?? 0.0,
            'code_valid' => $codeValid,
            'message' => $codeValid === false ? self::INVALID_COUPON : null,
        ];
    }

    public function publicPromotions(Tenant $tenant): array
    {
        if (! $tenant->usesModule('promotions')) {
            return [];
        }

        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        return Promotion::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->whereNull('code')
            ->whereDate('ends_on', '>=', $today)
            ->with(['services' => fn ($query) => $query->withoutGlobalScope('tenant')->select('services.id')])
            ->orderBy('starts_on')
            ->get()
            ->reject(fn (Promotion $promotion) => $promotion->applies_by === PromotionWindow::Agendamento && $promotion->starts_on->toDateString() > $today)
            ->reject(fn (Promotion $promotion) => $promotion->max_uses !== null && $this->used($promotion) >= $promotion->max_uses)
            ->map(fn (Promotion $promotion) => [
                'id' => $promotion->id,
                'name' => $promotion->name,
                'description' => $promotion->description,
                'label' => $promotion->discountLabel(),
                'type' => $promotion->discount_type->value,
                'value' => (float) $promotion->discount_value,
                'applies_by' => $promotion->applies_by->value,
                'starts_on' => $promotion->starts_on->toDateString(),
                'ends_on' => $promotion->ends_on->toDateString(),
                'period' => $this->periodLabel($promotion, $today),
                'service_ids' => $promotion->services->pluck('id')->values()->all(),
            ])
            ->values()
            ->all();
    }

    public function hasCoupons(Tenant $tenant): bool
    {
        return $tenant->usesModule('promotions') && Promotion::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->active()->whereNotNull('code')->exists();
    }

    public function periodLabel(Promotion $promotion, string $today): string
    {
        $end = $promotion->ends_on->format('d/m');

        $range = match (true) {
            $promotion->ends_on->toDateString() === $today => 'só hoje',
            $promotion->starts_on->toDateString() <= $today => "até {$end}",
            $promotion->starts_on->equalTo($promotion->ends_on) => 'em '.$end,
            default => 'de '.$promotion->starts_on->format('d/m').' a '.$end,
        };

        return $promotion->applies_by === PromotionWindow::Agendamento
            ? "Agendando {$range}"
            : "Atendimentos {$range}";
    }

    public function format(Promotion $promotion): array
    {
        $stats = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('promotion_id', $promotion->id)
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->selectRaw('count(*) as uses, coalesce(sum(discount), 0) as discount, coalesce(sum(price), 0) as revenue')
            ->first();

        return [
            'id' => $promotion->id,
            'name' => $promotion->name,
            'description' => $promotion->description,
            'discount_type' => $promotion->discount_type->value,
            'discount_value' => (float) $promotion->discount_value,
            'label' => $promotion->discountLabel(),
            'applies_by' => $promotion->applies_by->value,
            'applies_label' => $promotion->applies_by->label(),
            'starts_on' => $promotion->starts_on->toDateString(),
            'ends_on' => $promotion->ends_on->toDateString(),
            'period' => BrazilianDate::date($promotion->starts_on).' a '.BrazilianDate::date($promotion->ends_on),
            'code' => $promotion->code,
            'max_uses' => $promotion->max_uses,
            'active' => $promotion->active,
            'services' => $promotion->services->map(fn ($service) => ['id' => $service->id, 'name' => $service->name])->values()->all(),
            'uses' => (int) ($stats->uses ?? 0),
            'discount_given' => round((float) ($stats->discount ?? 0), 2),
            'revenue' => round((float) ($stats->revenue ?? 0), 2),
            'status' => $this->status($promotion),
        ];
    }

    protected function status(Promotion $promotion): array
    {
        $today = now($this->timezoneOf($promotion->tenant_id))->toDateString();

        return match (true) {
            ! $promotion->active => ['label' => 'Desativada', 'color' => 'zinc'],
            $promotion->ends_on->toDateString() < $today => ['label' => 'Encerrada', 'color' => 'zinc'],
            $promotion->max_uses !== null && $this->used($promotion) >= $promotion->max_uses => ['label' => 'Esgotada', 'color' => 'amber'],
            $promotion->starts_on->toDateString() > $today => ['label' => 'Agendada', 'color' => 'blue'],
            default => ['label' => 'No ar', 'color' => 'green'],
        };
    }

    protected function timezoneOf(int $tenantId): string
    {
        return Tenant::query()->find($tenantId)?->timezone ?? config('app.timezone');
    }

    public function occasions(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        $build = function (string $name, callable $end, int $daysBefore) use ($today) {
            foreach ([$today->year, $today->year + 1] as $year) {
                $last = $end($year);

                if ($last->greaterThanOrEqualTo($today)) {
                    return ['name' => $name, 'starts_on' => $last->subDays($daysBefore)->toDateString(), 'ends_on' => $last->toDateString()];
                }
            }
        };

        $nthSunday = fn (int $year, int $month, int $nth) => CarbonImmutable::create($year, $month, 1)->nthOfMonth($nth, CarbonImmutable::SUNDAY);

        return collect([
            $build('Dia das Mães', fn ($year) => $nthSunday($year, 5, 2), 6),
            $build('Dia dos Namorados', fn ($year) => CarbonImmutable::create($year, 6, 12), 6),
            $build('Dia dos Pais', fn ($year) => $nthSunday($year, 8, 2), 6),
            $build('Dia das Crianças', fn ($year) => CarbonImmutable::create($year, 10, 12), 6),
            $build('Black Friday', function ($year) {
                $last = CarbonImmutable::create($year, 11, 30);

                return ($last->isFriday() ? $last : $last->previous(CarbonImmutable::FRIDAY))->addDays(3);
            }, 3),
            $build('Natal', fn ($year) => CarbonImmutable::create($year, 12, 24), 9),
        ])->sortBy('starts_on')->values()->all();
    }
}
