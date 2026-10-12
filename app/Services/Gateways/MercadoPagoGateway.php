<?php

namespace App\Services\Gateways;

use App\Contracts\PixGateway;
use App\Exceptions\PaymentGatewayException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MercadoPagoGateway implements PixGateway
{
    public const PAID = ['processed'];

    public const PENDING = ['created', 'action_required', 'processing'];

    public const MIN_EXPIRATION_MINUTES = 30;

    public function account(array $credentials): string
    {
        $token = (string) ($credentials['access_token'] ?? '');

        if (str_starts_with($token, 'TEST-')) {
            throw new PaymentGatewayException('Esse é o Access Token de teste. Use o de produção, que começa com APP_USR-.');
        }

        if (preg_match('/^APP_USR-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $token)) {
            throw new PaymentGatewayException('Essa é a Public Key. Copie o Access Token, que fica logo abaixo dela nas credenciais de produção e é bem mais longo.');
        }

        if (! str_starts_with($token, 'APP_USR-')) {
            throw new PaymentGatewayException('O Access Token de produção começa com APP_USR- e é o mais longo das credenciais. Client ID e Client Secret não servem aqui.');
        }

        $response = $this->send(fn () => $this->client($credentials)->get('/users/me'));

        if ($response->successful()) {
            $data = $response->json();

            return trim((string) ($data['nickname'] ?? $data['email'] ?? $data['id'] ?? 'Conta Mercado Pago'));
        }

        $check = $this->send(fn () => $this->client($credentials)->get('/v1/payment_methods'));

        Log::warning('Mercado Pago recusou a conferência da conta.', [
            'users_me' => $response->status(),
            'payment_methods' => $check->status(),
            'reason' => Str::limit((string) ($response->json('message') ?? $response->json('error') ?? ''), 120),
        ]);

        if ($check->successful()) {
            return 'Conta Mercado Pago';
        }

        if (in_array($check->status(), [401, 403], true)) {
            throw new PaymentGatewayException('O Mercado Pago não aceitou esse Access Token. Use o Access Token de produção da aplicação (começa com APP_USR-), não a Public Key, e copie inteiro.');
        }

        $this->guard($check);

        return 'Conta Mercado Pago';
    }

    public function create(array $credentials, array $charge): array
    {
        $amount = number_format(round((float) $charge['amount'], 2), 2, '.', '');
        $minutes = max(self::MIN_EXPIRATION_MINUTES, (int) ceil(CarbonImmutable::now()->diffInSeconds($charge['expires_at'], false) / 60));

        $body = [
            'type' => 'online',
            'processing_mode' => 'automatic',
            'total_amount' => $amount,
            'external_reference' => $charge['reference'],
            'description' => Str::limit($charge['description'], 240, ''),
            'transactions' => [
                'payments' => [[
                    'amount' => $amount,
                    'payment_method' => ['id' => 'pix', 'type' => 'bank_transfer'],
                    'expiration_time' => 'PT'.$minutes.'M',
                ]],
            ],
            'payer' => ['email' => $charge['payer_email']],
        ];

        $response = $this->send(fn () => $this->client($credentials)
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post('/v1/orders', $body));

        $this->guard($response);

        $data = $response->json();
        $code = data_get($data, 'transactions.payments.0.payment_method.qr_code');

        if (! isset($data['id']) || ! $code) {
            throw new PaymentGatewayException('O Mercado Pago não devolveu o código do Pix. Tente de novo em instantes.');
        }

        return [
            'id' => (string) $data['id'],
            'code' => $code,
        ];
    }

    public function fetch(array $credentials, string $id): array
    {
        $response = $this->send(fn () => $this->client($credentials)->get('/v1/orders/'.rawurlencode($id)));

        $this->guard($response);

        $data = $response->json();
        $status = (string) ($data['status'] ?? '');
        $paid = in_array($status, self::PAID, true);
        $amount = (float) ($data['total_paid_amount'] ?? $data['total_amount'] ?? 0);
        $fee = $paid ? $this->fee($credentials, $this->paymentNumber($data)) : null;

        return [
            'status' => match (true) {
                $paid => 'paid',
                in_array($status, self::PENDING, true) => 'pending',
                default => 'cancelled',
            },
            'amount' => $amount,
            'fee' => $fee,
            'net' => $fee !== null ? round($amount - $fee, 2) : null,
            'paid_at' => $paid && ! empty($data['last_updated_date']) ? CarbonImmutable::parse($data['last_updated_date']) : null,
            'reference' => $data['external_reference'] ?? null,
        ];
    }

    public function cancel(array $credentials, string $id): void
    {
        $response = $this->send(fn () => $this->client($credentials)
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post('/v1/orders/'.rawurlencode($id).'/cancel'));

        if ($response->successful() || $response->status() === 409) {
            return;
        }

        $this->guard($response);
    }

    public function validNotification(array $credentials, string $id, ?string $signature, ?string $requestId): bool
    {
        $secret = $credentials['webhook_secret'] ?? null;

        if (! $secret) {
            return true;
        }

        $parts = [];

        foreach (explode(',', (string) $signature) as $piece) {
            [$key, $value] = array_pad(explode('=', trim($piece), 2), 2, null);
            $parts[$key] = $value;
        }

        if (empty($parts['ts']) || empty($parts['v1'])) {
            return false;
        }

        foreach (array_unique([$id, Str::lower($id)]) as $candidate) {
            $manifest = 'id:'.$candidate.';'.($requestId ? 'request-id:'.$requestId.';' : '').'ts:'.$parts['ts'].';';

            if (hash_equals(hash_hmac('sha256', $manifest, $secret), (string) $parts['v1'])) {
                return true;
            }
        }

        return false;
    }

    protected function paymentNumber(array $order): string
    {
        $reference = (string) data_get($order, 'transactions.payments.0.reference_id', '');

        if (preg_match('/^\d+$/', $reference)) {
            return $reference;
        }

        preg_match('#/payments/(\d+)/#', (string) data_get($order, 'transactions.payments.0.payment_method.ticket_url', ''), $match);

        return $match[1] ?? '';
    }

    protected function fee(array $credentials, string $paymentId): ?float
    {
        if (! preg_match('/^\d+$/', $paymentId)) {
            return null;
        }

        try {
            $response = $this->client($credentials)->get('/v1/payments/'.$paymentId);

            if (! $response->successful()) {
                return null;
            }

            return round(collect($response->json('fee_details') ?? [])->sum(fn ($fee) => (float) ($fee['amount'] ?? 0)), 2);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function client(array $credentials): PendingRequest
    {
        $token = $credentials['access_token'] ?? null;

        if (! $token) {
            throw new PaymentGatewayException('O negócio ainda não conectou a conta do Mercado Pago.');
        }

        return Http::baseUrl(rtrim((string) config('payments.mercadopago.base_url'), '/'))
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    protected function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new PaymentGatewayException('Não foi possível falar com o Mercado Pago agora. Tente de novo em instantes.');
        }
    }

    protected function guard(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        Log::warning('Mercado Pago recusou a chamada.', [
            'status' => $response->status(),
            'errors' => Str::limit(json_encode($response->json('errors') ?? $response->json('message') ?? $response->json('error')), 500),
        ]);

        if ($response->status() === 401 || $response->status() === 403) {
            throw new PaymentGatewayException('O Mercado Pago recusou a conta conectada. O dono do negócio precisa conectar de novo.');
        }

        throw new PaymentGatewayException('O Mercado Pago não respondeu como esperado. Tente de novo em instantes.');
    }
}
