<?php

namespace App\Console\Commands;

use App\Models\PushSubscription;
use Illuminate\Console\Command;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Throwable;

class TestPush extends Command
{
    protected $signature = 'marcai:push:teste {--user= : Enviar só para as inscrições deste usuário}';

    protected $description = 'Envia um push de teste e mostra a resposta crua de cada provedor';

    public function handle(): int
    {
        if (! config('webpush.enabled')) {
            $this->error('webpush.enabled está falso: faltam VAPID_PUBLIC_KEY ou VAPID_PRIVATE_KEY.');

            return self::FAILURE;
        }

        $this->checkKeyPair();

        $subscriptions = PushSubscription::query()
            ->when($this->option('user'), fn ($query, $user) => $query->where('user_id', $user))
            ->get();

        $this->line('Inscrições encontradas: '.$subscriptions->count());

        if ($subscriptions->isEmpty()) {
            $this->warn('Nenhuma inscrição. Ligue o push no sino do painel e rode de novo.');

            return self::SUCCESS;
        }

        $push = new WebPush(['VAPID' => [
            'subject' => config('webpush.subject'),
            'publicKey' => config('webpush.public_key'),
            'privateKey' => config('webpush.private_key'),
        ]]);

        foreach ($subscriptions as $subscription) {
            $push->queueNotification(
                Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                    'contentEncoding' => $subscription->content_encoding,
                ]),
                json_encode(['title' => 'Teste do Marcaí', 'body' => 'Se você está vendo isso, o push funciona.'], JSON_UNESCAPED_UNICODE)
            );
        }

        foreach ($push->flush() as $report) {
            $this->newLine();
            $this->line('provedor: '.parse_url($report->getEndpoint(), PHP_URL_HOST));
            $this->line('sucesso: '.var_export($report->isSuccess(), true));
            $this->line('status: '.($report->getResponse()?->getStatusCode() ?? 'sem resposta'));
            $this->line('expirada: '.var_export($report->isSubscriptionExpired(), true));

            if (! $report->isSuccess()) {
                $this->warn('motivo: '.$report->getReason());
                $this->warn('corpo: '.substr((string) $report->getResponse()?->getBody(), 0, 300));
            }
        }

        return self::SUCCESS;
    }

    protected function checkKeyPair(): void
    {
        try {
            $validated = VAPID::validate([
                'subject' => config('webpush.subject'),
                'publicKey' => config('webpush.public_key'),
                'privateKey' => config('webpush.private_key'),
            ]);

            $derived = rtrim(strtr(base64_encode($validated['publicKey']), '+/', '-_'), '=');

            if ($derived === config('webpush.public_key')) {
                $this->info('Par VAPID confere.');

                return;
            }

            $this->error('A chave pública configurada NÃO corresponde à privada. Toda inscrição será recusada.');
        } catch (Throwable $exception) {
            $this->error('Par VAPID inválido: '.$exception->getMessage());
        }
    }
}
