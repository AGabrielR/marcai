<?php

namespace App\Services;

use App\Enums\FulfillmentType;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\ClubPlan;
use App\Models\ClubMembership;
use App\Models\ClubStandingOrder;
use App\Models\Service;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StandingOrderService
{
    public const DAYS_AHEAD = 7;

    public function __construct(
        protected OrderService $orders,
        protected TenantContext $context,
    ) {}

    public function getAll(): Collection
    {
        return ClubStandingOrder::query()->with(['items.product', 'location'])->orderBy('weekday')->orderBy('start_time')->get();
    }

    public function findOrFail(int $id): ClubStandingOrder
    {
        return ClubStandingOrder::query()->findOrFail($id);
    }

    public function forMembership(ClubMembership $membership): Collection
    {
        return $membership->standingOrders()
            ->with(['items.product', 'location'])
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get();
    }

    public function create(ClubMembership $membership, array $data): ClubStandingOrder
    {
        $items = $this->pullItems($data);

        $standing = DB::transaction(function () use ($membership, $data, $items) {
            $standing = ClubStandingOrder::create($this->normalize($data) + [
                'tenant_id' => $membership->tenant_id,
                'club_membership_id' => $membership->id,
            ]);

            $this->syncItems($standing, $items);

            return $standing;
        });

        $this->generateFor($standing->refresh());

        return $standing->load('items.product');
    }

    public function update(ClubStandingOrder $standing, array $data): ClubStandingOrder
    {
        $items = array_key_exists('items', $data) ? $this->pullItems($data) : null;

        DB::transaction(function () use ($standing, $data, $items) {
            $standing->update($this->normalize($data));

            if ($items !== null) {
                $this->syncItems($standing, $items);
            }
        });

        $this->generateFor($standing->refresh());

        return $standing->load('items.product');
    }

    public function delete(ClubStandingOrder $standing): void
    {
        $standing->delete();
    }

    public function toggleActive(ClubStandingOrder $standing): ClubStandingOrder
    {
        $standing->update(['active' => ! $standing->active]);

        if ($standing->active) {
            $this->generateFor($standing->refresh());
        }

        return $standing->refresh();
    }

    protected function normalize(array $data): array
    {
        $fulfillment = FulfillmentType::from((int) ($data['fulfillment'] ?? FulfillmentType::Retirada->value));

        return array_filter([
            'weekday' => isset($data['weekday']) ? (int) $data['weekday'] : null,
            'start_time' => isset($data['start_time']) ? substr($data['start_time'], 0, 5).':00' : null,
            'fulfillment' => $fulfillment,
            'delivery_address' => $fulfillment->requiresAddress() ? trim((string) ($data['delivery_address'] ?? '')) : null,
            'location_id' => $data['location_id'] ?? null,
            'active' => array_key_exists('active', $data) ? (bool) $data['active'] : null,
        ], fn ($value, $key) => $value !== null || in_array($key, ['delivery_address', 'location_id'], true), ARRAY_FILTER_USE_BOTH);
    }

    protected function pullItems(array &$data): array
    {
        $items = collect($data['items'] ?? [])
            ->map(fn ($item) => ['service_id' => (int) ($item['service_id'] ?? 0), 'quantity' => (int) ($item['quantity'] ?? 0)])
            ->filter(fn ($item) => $item['service_id'] > 0 && $item['quantity'] > 0)
            ->groupBy('service_id')
            ->map(fn ($rows, $id) => ['service_id' => (int) $id, 'quantity' => (int) $rows->sum('quantity')])
            ->values()
            ->all();

        unset($data['items']);

        $known = Service::query()->whereIn('id', array_column($items, 'service_id'))->pluck('id')->all();

        return array_values(array_filter($items, fn ($item) => in_array($item['service_id'], $known, true)));
    }

    protected function syncItems(ClubStandingOrder $standing, array $items): void
    {
        $standing->items()->delete();

        foreach ($items as $item) {
            $standing->items()->create($item);
        }
    }

    public function generate(?CarbonImmutable $now = null): array
    {
        $digest = [];

        ClubStandingOrder::query()
            ->withoutGlobalScope('tenant')
            ->active()
            ->whereHas('membership', fn ($query) => $query->withoutGlobalScope('tenant')->covering())
            ->with(['membership.customer', 'items'])
            ->orderBy('tenant_id')
            ->get()
            ->each(function (ClubStandingOrder $standing) use (&$digest, $now) {
                $result = $this->generateFor($standing, $now);

                if ($result['created'] === [] && $result['skipped'] === []) {
                    return;
                }

                $digest[$standing->tenant_id] ??= ['tenant' => Tenant::query()->find($standing->tenant_id), 'created' => [], 'skipped' => []];
                $digest[$standing->tenant_id]['created'] = array_merge($digest[$standing->tenant_id]['created'], $result['created']);
                $digest[$standing->tenant_id]['skipped'] = array_merge($digest[$standing->tenant_id]['skipped'], $result['skipped']);
            });

        return array_values($digest);
    }

    public function generateFor(ClubStandingOrder $standing, ?CarbonImmutable $now = null): array
    {
        $result = ['created' => [], 'skipped' => []];
        $tenant = Tenant::query()->find($standing->tenant_id);
        $membership = $standing->membership()->with('customer')->first();
        $customer = $membership?->customer;

        if (! $standing->active || ! $tenant || ! $tenant->active || ! $tenant->sellsProducts()
            || ! $membership || ! $membership->status->covers() || ! $customer) {
            return $result;
        }

        $today = ($now ?? CarbonImmutable::now($tenant->timezone))->setTimezone($tenant->timezone)->startOfDay();
        $previous = $this->context->current();
        $this->context->set($tenant);

        try {
            for ($offset = 1; $offset <= self::DAYS_AHEAD; $offset++) {
                $date = $today->addDays($offset);

                if ($date->dayOfWeek !== $standing->weekday->value || $date->lt(CarbonImmutable::parse($membership->started_on->toDateString()))) {
                    continue;
                }

                if (Appointment::withoutGlobalScope('tenant')->withTrashed()
                    ->where('club_standing_order_id', $standing->id)
                    ->whereDate('scheduled_date', $date->toDateString())
                    ->exists()) {
                    continue;
                }

                $items = $standing->items()->get()
                    ->map(fn ($item) => ['service_id' => $item->service_id, 'quantity' => $item->quantity])
                    ->all();

                $label = $customer->name.', '.$this->dayLabel($date, $standing->start_time);

                try {
                    $order = $this->orders->place($tenant, [
                        'items' => $items,
                        'fulfillment' => $standing->fulfillment->value,
                        'delivery_address' => $standing->delivery_address,
                        'location_id' => $standing->location_id,
                        'scheduled_date' => $date->toDateString(),
                        'start_time' => substr($standing->start_time, 0, 5),
                        'customer_name' => $customer->name,
                        'customer_phone' => $customer->contactPhone(),
                        'customer_email' => $customer->email,
                    ], fromPanel: true);

                    $order->forceFill(['club_standing_order_id' => $standing->id])->save();
                    $result['created'][] = $label;
                } catch (ValidationException|ModelNotFoundException|HttpException $exception) {
                    Log::info('pedido fixo pulado', ['standing_order' => $standing->id, 'date' => $date->toDateString(), 'reason' => $exception->getMessage()]);
                    $result['skipped'][] = $label;
                }
            }
        } finally {
            $this->context->set($previous);
        }

        return $result;
    }

    public function windowsFor(Tenant $tenant): array
    {
        $interval = max(5, (int) $tenant->slot_interval_minutes);
        $windows = [];

        BusinessHour::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->orderBy('opens_at')
            ->get()
            ->each(function (BusinessHour $hour) use (&$windows, $interval) {
                $start = CarbonImmutable::parse($hour->opens_at);
                $end = CarbonImmutable::parse($hour->closes_at);

                for ($slot = $start; $slot->addMinutes($interval)->lte($end); $slot = $slot->addMinutes($interval)) {
                    $windows[(int) ($hour->weekday instanceof Weekday ? $hour->weekday->value : $hour->weekday)][] = $slot->format('H:i');
                }
            });

        return collect($windows)->map(fn ($times) => array_values(array_unique($times)))->all();
    }

    public function format(ClubStandingOrder $standing): array
    {
        $items = $standing->relationLoaded('items') ? $standing->items : $standing->items()->with('product')->get();

        return [
            'id' => $standing->id,
            'weekday' => $standing->weekday->value,
            'start_time' => substr($standing->start_time, 0, 5),
            'fulfillment' => $standing->fulfillment->value,
            'delivery_address' => $standing->delivery_address,
            'location_id' => $standing->location_id,
            'active' => $standing->active,
            'label' => self::everyLabel($standing->weekday).', '.substr($standing->start_time, 0, 5)
                .' · '.$standing->fulfillment->label(),
            'items' => $items->map(fn ($item) => [
                'service_id' => $item->service_id,
                'name' => $item->product?->name ?? 'Produto removido',
                'quantity' => $item->quantity,
                'available' => (bool) ($item->product && $item->product->active && ! $item->product->trashed()),
            ])->values()->all(),
        ];
    }

    public static function everyLabel(Weekday $weekday): string
    {
        $name = ClubPlan::DAY_NAMES[$weekday->value];

        return (in_array($weekday, [Weekday::Domingo, Weekday::Sabado], true) ? 'Todo ' : 'Toda ').$name;
    }

    protected function dayLabel(CarbonImmutable $date, string $time): string
    {
        return ClubPlan::DAY_NAMES[$date->dayOfWeek].' '.BrazilianDate::date($date).' às '.substr($time, 0, 5);
    }
}
