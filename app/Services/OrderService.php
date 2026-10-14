<?php

namespace App\Services;

use App\Enums\BookingChannel;
use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Events\AppointmentCreated;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Location;
use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        protected AvailabilityService $availability,
        protected CustomerService $customers,
        protected PromotionService $promotions,
        protected ClubService $clubs,
    ) {}

    public function resolveItems(Tenant $tenant, array $items): Collection
    {
        $catalog = Service::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->whereNull('quote_form')
            ->get()
            ->keyBy('id');

        return (new Collection($items))
            ->map(function (array $item) use ($catalog) {
                $quantity = (int) ($item['quantity'] ?? 0);
                $product = $catalog->get((int) ($item['service_id'] ?? 0));

                if (! $product || $quantity < 1) {
                    return null;
                }

                $unitPrice = (float) ($product->price ?? 0);

                return [
                    'service_id' => $product->id,
                    'name' => $product->name,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'total' => round($unitPrice * $quantity, 2),
                ];
            })
            ->filter()
            ->values();
    }

    public function totals(Tenant $tenant, Collection $items, ?FulfillmentType $fulfillment): array
    {
        $subtotal = round((float) $items->sum('total'), 2);
        $deliveryFee = 0.0;

        if ($fulfillment === FulfillmentType::Entrega) {
            $deliveryFee = round((float) ($tenant->delivery_fee ?? 0), 2);
        }

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'total' => round($subtotal + $deliveryFee, 2),
        ];
    }

    public function place(Tenant $tenant, array $data, bool $fromPanel = false): Appointment
    {
        abort_unless($tenant->sellsProducts(), 404);

        $items = $this->resolveItems($tenant, $data['items'] ?? []);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Escolha ao menos um produto.',
            ]);
        }

        $fulfillment = FulfillmentType::from((int) ($data['fulfillment'] ?? FulfillmentType::Retirada->value));

        if ($fulfillment === FulfillmentType::Entrega && ! $tenant->usesDelivery()) {
            throw ValidationException::withMessages([
                'fulfillment' => 'Este negócio não faz entrega no momento.',
            ]);
        }

        if ($fulfillment->requiresAddress() && blank($data['delivery_address'] ?? null)) {
            throw ValidationException::withMessages([
                'delivery_address' => 'Informe o endereço de entrega.',
            ]);
        }

        $location = null;

        if ($tenant->usesLocations() && ! empty($data['location_id'])) {
            $location = Location::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->active()
                ->findOrFail($data['location_id']);
        }

        $reference = Service::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->findOrFail($items->first()['service_id']);

        $date = $data['scheduled_date'];
        $time = substr($data['start_time'], 0, 5);
        $totals = $this->totals($tenant, $items, $fulfillment);

        $lock = Cache::lock("tenant:{$tenant->id}:booking:{$date}", 10);

        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'start_time' => 'Não foi possível reservar agora. Tente novamente em instantes.',
            ]);
        }

        try {
            $this->availability->forgetDate($tenant, $date);

            if (! $this->availability->isSlotAvailable($tenant, $reference, $date, $time, $location)) {
                throw ValidationException::withMessages([
                    'start_time' => 'Esta janela não está mais disponível. Escolha outra.',
                ]);
            }

            $order = DB::transaction(function () use ($tenant, $data, $items, $reference, $location, $fulfillment, $totals, $date, $time, $fromPanel) {
                $deal = $this->promotions->apply(
                    $tenant,
                    $items->map(fn (array $item) => ['service_id' => $item['service_id'], 'total' => $item['total']])->all(),
                    $date,
                    $fromPanel ? null : ($data['coupon'] ?? null)
                );

                $who = $this->customers->resolveDetailed(
                    $tenant,
                    $data['customer_phone'],
                    $data['customer_name'],
                    $data['customer_email'] ?? null
                );

                $order = Appointment::create([
                    'tenant_id' => $tenant->id,
                    'customer_id' => $who['customer']?->id,
                    'customer_unsure' => $who['unsure'],
                    'service_id' => $reference->id,
                    'location_id' => $location?->id,
                    'professional_id' => null,
                    'code' => $this->generateCode(),
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'customer_email' => $data['customer_email'] ?? null,
                    'scheduled_date' => $date,
                    'start_time' => $time.':00',
                    'end_time' => $this->availability->endTimeFor($tenant, $reference, $time),
                    'slots' => 1,
                    'price' => round($totals['total'] - ($deal['discount'] ?? 0), 2),
                    'promotion_id' => $deal ? $deal['promotion']->id : null,
                    'discount' => $deal['discount'] ?? null,
                    'status' => $fromPanel ? AppointmentStatus::Confirmado : AppointmentStatus::Pendente,
                    'channel' => $fromPanel ? BookingChannel::Painel : BookingChannel::Site,
                    'notes' => $data['notes'] ?? null,
                    'fulfillment' => $fulfillment,
                    'delivery_address' => $fulfillment->requiresAddress() ? $data['delivery_address'] : null,
                    'delivery_fee' => $totals['delivery_fee'] ?: null,
                ]);

                foreach ($items as $item) {
                    AppointmentItem::create($item + ['appointment_id' => $order->id]);
                }

                $this->clubs->cover($order);

                return $order->refresh();
            });

            $this->availability->forgetDate($tenant, $date);

            $order->load(['service', 'location', 'items', 'tenant']);

            if (! $fromPanel) {
                AppointmentCreated::dispatch($order);
            }

            return $order;
        } finally {
            $lock->release();
        }
    }

    protected function generateCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Appointment::withoutGlobalScope('tenant')->where('code', $code)->withTrashed()->exists());

        return $code;
    }
}
