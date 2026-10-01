<?php

namespace App\Services;

use App\Enums\ChangeRequestStatus;
use App\Models\Plan;
use App\Models\SubscriptionChangeRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;

class SubscriptionChangeService
{
    public const WATCHED = ['plan_id', 'subscription_status', 'subscription_price', 'subscription_cycle'];

    public function __construct(protected BillingService $billing) {}

    public function diff(Tenant $tenant, array $data): array
    {
        $subscription = $tenant->subscription;

        if (! $subscription) {
            return [];
        }

        $current = [
            'plan_id' => $subscription->plan_id,
            'subscription_status' => $subscription->status->value,
            'subscription_price' => (float) $subscription->price,
            'subscription_cycle' => ($subscription->cycle ?? \App\Enums\BillingCycle::Mensal)->value,
        ];

        $changes = [];

        foreach (self::WATCHED as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }

            $new = $field === 'subscription_price' ? (float) $data[$field] : (int) $data[$field];

            if ($new !== $current[$field]) {
                $changes[$field] = ['from' => $current[$field], 'to' => $new];
            }
        }

        return $changes;
    }

    public function requestDeactivation(Tenant $tenant, User $user): SubscriptionChangeRequest
    {
        return $this->request($tenant, $user, [
            'tenant_active' => ['from' => (bool) $tenant->active, 'to' => ! $tenant->active],
        ]);
    }

    public function requestRemoval(Tenant $tenant, User $user): SubscriptionChangeRequest
    {
        return $this->request($tenant, $user, [
            'tenant_removal' => ['from' => false, 'to' => true],
        ]);
    }

    public function request(Tenant $tenant, User $user, array $changes): SubscriptionChangeRequest
    {
        SubscriptionChangeRequest::where('tenant_id', $tenant->id)->pending()->delete();

        return SubscriptionChangeRequest::create([
            'tenant_id' => $tenant->id,
            'requested_by_id' => $user->id,
            'status' => ChangeRequestStatus::Pendente,
            'changes' => $changes,
        ]);
    }

    public function approve(SubscriptionChangeRequest $request, User $admin): void
    {
        $tenant = $request->tenant;
        $changes = $request->changes;

        if ($tenant && array_key_exists('tenant_removal', $changes)) {
            app(TenantService::class)->delete($tenant);
        } elseif ($tenant && array_key_exists('tenant_active', $changes)) {
            $tenant->update(['active' => (bool) $changes['tenant_active']['to']]);
            app(AvailabilityService::class)->bumpVersion($tenant);
        } else {
            $subscription = $tenant?->subscription;

            if ($subscription) {
                $payload = [];

                foreach ($changes as $field => $move) {
                    $payload[match ($field) {
                        'plan_id' => 'plan_id',
                        'subscription_status' => 'status',
                        'subscription_price' => 'price',
                        'subscription_cycle' => 'cycle',
                    }] = $move['to'];
                }

                $this->billing->update($subscription, $payload);
            }
        }

        $request->update([
            'status' => ChangeRequestStatus::Aprovada,
            'reviewed_by_id' => $admin->id,
            'reviewed_at' => now(),
        ]);
    }

    public function reject(SubscriptionChangeRequest $request, User $admin, ?string $note = null): void
    {
        $request->update([
            'status' => ChangeRequestStatus::Recusada,
            'reviewed_by_id' => $admin->id,
            'reviewed_at' => now(),
            'note' => $note,
        ]);
    }

    public function pending(): Collection
    {
        return SubscriptionChangeRequest::query()
            ->pending()
            ->with(['tenant', 'requestedBy'])
            ->latest()
            ->get();
    }

    public function describe(SubscriptionChangeRequest $request): array
    {
        $plans = Plan::withTrashed()->pluck('name', 'id');

        $lines = [];

        foreach ($request->changes as $field => $move) {
            $lines[] = match ($field) {
                'plan_id' => [
                    'label' => 'Plano',
                    'from' => $plans[$move['from']] ?? '—',
                    'to' => $plans[$move['to']] ?? '—',
                ],
                'subscription_status' => [
                    'label' => 'Situação',
                    'from' => \App\Enums\SubscriptionStatus::from($move['from'])->label(),
                    'to' => \App\Enums\SubscriptionStatus::from($move['to'])->label(),
                ],
                'subscription_price' => [
                    'label' => 'Valor por mês',
                    'from' => 'R$ '.number_format((float) $move['from'], 2, ',', '.'),
                    'to' => 'R$ '.number_format((float) $move['to'], 2, ',', '.'),
                ],
                'subscription_cycle' => [
                    'label' => 'Ciclo de cobrança',
                    'from' => \App\Enums\BillingCycle::from($move['from'])->label(),
                    'to' => \App\Enums\BillingCycle::from($move['to'])->label(),
                ],
                'tenant_active' => [
                    'label' => 'Situação do cliente',
                    'from' => $move['from'] ? 'Ativo' : 'Inativo',
                    'to' => $move['to'] ? 'Ativo' : 'Inativo',
                ],
                'tenant_removal' => [
                    'label' => 'Exclusão do cliente',
                    'from' => 'Cadastrado',
                    'to' => 'Excluir',
                ],
                default => ['label' => $field, 'from' => (string) $move['from'], 'to' => (string) $move['to']],
            };
        }

        return [
            'id' => $request->id,
            'tenant' => ['id' => $request->tenant?->id, 'name' => $request->tenant?->name],
            'requested_by' => $request->requestedBy?->name,
            'created_at' => \App\Support\BrazilianDate::dateTime($request->created_at),
            'lines' => $lines,
        ];
    }
}
