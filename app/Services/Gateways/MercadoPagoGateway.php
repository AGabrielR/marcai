<?php

namespace App\Services\Gateways;

use App\Contracts\PixGateway;
use App\Exceptions\PaymentGatewayException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class MercadoPagoGateway implements PixGateway
{
    public const PAID = ['approved'];

    public const PENDING = ['pending', 'in_process', 'authorized', 'in_mediation'];

    public function account(array $credentials): string
    {
        $response = $this->send(fn () => $this->client($credentials)->get('/users/me'));

        if ($response->status() === 401 || $response->status() === 403) {
            throw new PaymentGatewayException('O Mercado Pago não aceitou esse Access Token. Confira se copiou o de produção, inteiro.');
        }

        $this->guard($response);

        $data = $response->json();

        return trim((string) ($data['nickname'] ?? $data['email'] ?? $data['id'] ?? 'Conta Mercado Pago'));
    }

    public function create(array $credentials, array $charge): array
    {
        $body = array_filter([
            'transaction_amount' => round((float) $charge['amount'], 2),
            'description' => Str::limit($charge['description'], 240, ''),
            'payment_method_id' => 'pix',
            'external_reference' => $charge['reference'],
            'date_of_expiration' => $charge['expires_at']->copy()->setTimezone('America/Sao_Paulo')->format('Y-m-d\TH:i:s.vP'),
            'notification_url' => $charge['notification_url'] ?? null,
            'payer' => ['email' => $charge['payer_email']],
        ], fn ($value) => $value !== null);

        $response = $this->send(fn () => $this->client($credentials)
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post('/v1/payments', $body));

        $this->guard($response);

        $data = $response->json();
        $code = data_get($data, 'point_of_interaction.transaction_data.qr_code');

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
        $response = $this->send(fn () => $this->client($credentials)->get('/v1/payments/'.rawurlencode($id)));

        $this->guard($response);

        $data = $response->json();
        $status = (string) ($data['status'] ?? '');

        return [
            'status' => match (true) {
                in_array($status, self::PAID, true) => 'paid',
                in_array($status, self::PENDING, true) => 'pending',
                default => 'cancelled',
            },
            'amount' => (float) ($data['transaction_amount'] ?? 0),
            'fee' => round(collect($data['fee_details'] ?? [])->sum(fn ($fee) => (float) ($fee['amount'] ?? 0)), 2),
            'net' => isset($data['transaction_details']['net_received_amount']) ? (float) $data['transaction_details']['net_received_amount'] : null,
            'paid_at' => ! empty($data['date_approved']) ? CarbonImmutable::parse($data['date_approved']) : null,
            'reference' => $data['external_reference'] ?? null,
        ];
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

        $manifest = 'id:'.Str::lower($id).';'.($requestId ? 'request-id:'.$requestId.';' : '').'ts:'.$parts['ts'].';';

        return hash_equals(hash_hmac('sha256', $manifest, $secret), (string) $parts['v1']);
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

        if ($response->status() === 401 || $response->status() === 403) {
            throw new PaymentGatewayException('O Mercado Pago recusou a conta conectada. O dono do negócio precisa conectar de novo.');
        }

        throw new PaymentGatewayException('O Mercado Pago não respondeu como esperado. Tente de novo em instantes.');
    }
}
