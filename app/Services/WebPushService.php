<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\PushSubscription;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushService
{
    public function enabled(): bool
    {
        return (bool) config('webpush.enabled');
    }

    public function publicKey(): ?string
    {
        return config('webpush.public_key');
    }

    public function store(int $userId, ?int $tenantId, array $data): PushSubscription
    {
        return PushSubscription::updateOrCreate(
            ['endpoint' => $data['endpoint']],
            [
                'user_id' => $userId,
                'tenant_id' => $tenantId,
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aesgcm',
                'user_agent' => $data['user_agent'] ?? null,
                'last_used_at' => now(),
            ]
        );
    }

    public function forget(string $endpoint): void
    {
        PushSubscription::where('endpoint', $endpoint)->delete();
    }

    public function sendToAgenda(Tenant $tenant, ?int $professionalId, array $payload): int
    {
        return $this->send(
            PushSubscription::where('tenant_id', $tenant->id)
                ->whereDoesntHave('user', fn ($query) => $query
                    ->where('role', UserRole::Funcionario->value)
                    ->whereNotNull('professional_id')
                    ->when($professionalId, fn ($query) => $query->where('professional_id', '!=', $professionalId)))
                ->get(),
            $payload
        );
    }

    public function sendToUsers(array $userIds, array $payload): int
    {
        if ($userIds === []) {
            return 0;
        }

        return $this->send(
            PushSubscription::whereIn('user_id', $userIds)->get(),
            $payload
        );
    }

    public function sendToOwners(Tenant $tenant, array $payload): int
    {
        return $this->send(
            PushSubscription::where('tenant_id', $tenant->id)
                ->whereDoesntHave('user', fn ($query) => $query->where('role', UserRole::Funcionario->value))
                ->get(),
            $payload
        );
    }

    public function send(Collection $subscriptions, array $payload): int
    {
        if (! $this->enabled() || $subscriptions->isEmpty()) {
            return 0;
        }

        try {
            $push = new WebPush([
                'VAPID' => [
                    'subject' => config('webpush.subject'),
                    'publicKey' => config('webpush.public_key'),
                    'privateKey' => config('webpush.private_key'),
                ],
            ]);

            $push->setDefaultOptions(['TTL' => config('webpush.ttl')]);
        } catch (Throwable $exception) {
            Log::warning('web push indisponível', ['erro' => $exception->getMessage()]);

            return 0;
        }

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);

        foreach ($subscriptions as $subscription) {
            $push->queueNotification($this->toSubscription($subscription), $body);
        }

        $sent = 0;

        foreach ($push->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;

                continue;
            }

            $context = [
                'endpoint' => $report->getEndpoint(),
                'motivo' => $report->getReason(),
                'status' => $report->getResponse()?->getStatusCode(),
            ];

            if ($report->isSubscriptionExpired()) {
                Log::warning('push: inscricao expirada, removendo', $context);
                $this->forget($report->getEndpoint());

                continue;
            }

            Log::warning('falha ao enviar push', $context);
        }

        return $sent;
    }

    protected function toSubscription(PushSubscription $subscription): Subscription
    {
        return Subscription::create([
            'endpoint' => $subscription->endpoint,
            'publicKey' => $subscription->public_key,
            'authToken' => $subscription->auth_token,
            'contentEncoding' => $subscription->content_encoding,
        ]);
    }
}
