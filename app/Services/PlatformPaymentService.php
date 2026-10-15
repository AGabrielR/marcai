<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Exceptions\PaymentGatewayException;
use App\Models\SubscriptionCharge;
use App\Services\Gateways\MercadoPagoGateway;
use App\Support\BrazilianDate;
use App\Support\QrCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PlatformPaymentService
{
    public const PIX_HOURS = 24;

    public function __construct(
        protected MercadoPagoGateway $gateway,
        protected SubscriptionChargeService $charges,
    ) {}

    public function enabled(): bool
    {
        return filled(config('payments.platform.access_token'));
    }

    protected function credentials(): array
    {
        return [
            'access_token' => config('payments.platform.access_token'),
            'webhook_secret' => config('payments.platform.webhook_secret'),
        ];
    }

    public function findByToken(string $token): SubscriptionCharge
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token), 404);

        return SubscriptionCharge::query()->with(['tenant', 'subscription.plan'])->where('pay_token', $token)->firstOrFail();
    }

    public function linkFor(SubscriptionCharge $charge): string
    {
        if (! $charge->pay_token) {
            $charge->forceFill(['pay_token' => Str::random(40)])->save();
        }

        return rtrim((string) config('app.url'), '/').'/mensalidade/'.$charge->pay_token;
    }

    public function discountPercent(): float
    {
        return max(0, min(50, (float) config('payments.platform.early_discount_percent')));
    }

    public function dueEnd(SubscriptionCharge $charge): CarbonImmutable
    {
        return CarbonImmutable::parse($charge->due_on->toDateString(), config('app.timezone'))->endOfDay();
    }

    public function withDiscount(SubscriptionCharge $charge, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now(config('app.timezone'));

        return $this->discountPercent() > 0 && $now->lessThanOrEqualTo($this->dueEnd($charge));
    }

    public function amountDue(SubscriptionCharge $charge, ?CarbonImmutable $now = null): float
    {
        $amount = (float) $charge->amount;

        return $this->withDiscount($charge, $now)
            ? round($amount * (1 - $this->discountPercent() / 100), 2)
            : $amount;
    }

    public function startPix(SubscriptionCharge $charge): SubscriptionCharge
    {
        $this->guardOpen($charge);

        $now = CarbonImmutable::now(config('app.timezone'));
        $amount = $this->amountDue($charge, $now);

        if ($this->pixOpen($charge, $now) && (float) $charge->pix_amount === $amount) {
            return $charge;
        }

        if ($charge->gateway_order_id && $charge->pix_code) {
            $this->cancelQuietly($charge->gateway_order_id);
        }

        $expires = $now->addHours(self::PIX_HOURS);

        if ($this->withDiscount($charge, $now) && $this->dueEnd($charge)->lessThan($expires)) {
            $expires = $this->dueEnd($charge);
        }

        $order = $this->gateway->create($this->credentials(), [
            'amount' => $amount,
            'reference' => 'marcai-charge-'.$charge->id,
            'description' => $this->charges->label($charge).' do Marcaí',
            'expires_at' => $expires,
            'payer_email' => config('payments.payer_email'),
        ]);

        $charge->forceFill([
            'gateway_order_id' => $order['id'],
            'pix_code' => $order['code'],
            'pix_amount' => $amount,
            'pix_expires_at' => $expires->max($now->addMinutes(MercadoPagoGateway::MIN_EXPIRATION_MINUTES)),
        ])->save();

        Log::channel('payments')->info('platform.pix.created', ['charge' => $charge->id, 'amount' => $amount, 'discount' => $amount < (float) $charge->amount]);

        return $charge->refresh();
    }

    public function startCard(SubscriptionCharge $charge): string
    {
        $this->guardOpen($charge);

        $amount = $this->amountDue($charge);
        $installments = $charge->cycle === BillingCycle::Anual ? max(1, (int) config('payments.platform.card_installments')) : 1;

        $preference = $this->gateway->preference($this->credentials(), [
            'amount' => $amount,
            'reference' => 'marcai-charge-'.$charge->id,
            'description' => $this->charges->label($charge).' do Marcaí',
            'installments' => $installments,
            'back_url' => $this->linkFor($charge),
            'notification_url' => rtrim((string) config('app.url'), '/').'/pagamentos/marcai',
        ]);

        Log::channel('payments')->info('platform.card.created', ['charge' => $charge->id, 'amount' => $amount, 'installments' => $installments]);

        return $preference['url'];
    }

    public function startAutoRenew(SubscriptionCharge $charge): string
    {
        $this->guardOpen($charge);

        $subscription = $charge->subscription;
        $owner = $subscription?->tenant?->users()->where('role', \App\Enums\UserRole::Cliente->value)->whereNotNull('email')->orderBy('id')->first();

        if (! $subscription || ! $owner) {
            throw new PaymentGatewayException('Este negócio não tem um dono com e-mail para ativar a renovação automática.');
        }

        if ($subscription->auto_renew_id && $subscription->auto_renew_status === 'authorized') {
            throw new PaymentGatewayException('A renovação automática já está ativa neste cartão.');
        }

        $annual = $subscription->cycle === BillingCycle::Anual;
        $amount = round($this->charges->amountFor($subscription) * (1 - $this->discountPercent() / 100), 2);
        $now = CarbonImmutable::now(config('app.timezone'));
        $due = $this->dueEnd($charge)->startOfDay()->setTime(9, 0);

        $plan = $this->gateway->preapproval($this->credentials(), [
            'amount' => $amount,
            'months' => $annual ? 12 : 1,
            'reference' => 'marcai-sub-'.$subscription->id,
            'description' => 'Assinatura do Marcaí'.($subscription->plan ? ' · plano '.$subscription->plan->name : '').($annual ? ' (anual)' : ' (mensal)'),
            'payer_email' => $owner->email,
            'back_url' => $this->linkFor($charge),
            'start_date' => $due->greaterThan($now->addMinutes(10)) ? $due->toIso8601String() : null,
        ]);

        $subscription->forceFill(['auto_renew_id' => $plan['id'], 'auto_renew_status' => 'pending'])->save();

        Log::channel('payments')->info('platform.autorenew.created', ['subscription' => $subscription->id, 'amount' => $amount, 'annual' => $annual]);

        return $plan['url'];
    }

    public function cancelAutoRenew(\App\Models\Subscription $subscription): void
    {
        if (! $subscription->auto_renew_id) {
            return;
        }

        if ($this->enabled()) {
            try {
                $this->gateway->cancelPreapproval($this->credentials(), $subscription->auto_renew_id);
            } catch (PaymentGatewayException $exception) {
                Log::channel('payments')->warning('platform.autorenew.cancel_failed', ['subscription' => $subscription->id, 'reason' => $exception->getMessage()]);
            }
        }

        $subscription->forceFill(['auto_renew_id' => null, 'auto_renew_status' => 'cancelled'])->save();

        Log::channel('payments')->info('platform.autorenew.cancelled', ['subscription' => $subscription->id]);
    }

    protected function autoRenewNotified(string $type, string $id): void
    {
        if (str_contains($type, 'authorized_payment')) {
            $payment = $this->gateway->authorizedPayment($this->credentials(), $id);
            $subscription = \App\Models\Subscription::query()->where('auto_renew_id', $payment['preapproval'])->first();

            if (! $subscription || $payment['status'] !== 'paid') {
                Log::channel('payments')->info('platform.autorenew.payment_ignored', ['status' => $payment['status'], 'known' => (bool) $subscription]);

                return;
            }

            $this->charges->generateCurrent();
            $charge = $this->charges->pendingFor($subscription);

            if (! $charge) {
                Log::channel('payments')->warning('platform.autorenew.unmatched', ['subscription' => $subscription->id, 'amount' => $payment['amount']]);

                return;
            }

            $this->settle($charge, $payment['amount'], 'recorrente', $payment['payment']);

            return;
        }

        $plan = $this->gateway->preapprovalStatus($this->credentials(), $id);
        $subscription = \App\Models\Subscription::query()->where('auto_renew_id', $plan['id'])->first();

        if ($subscription) {
            $subscription->forceFill(['auto_renew_status' => Str::limit($plan['status'], 20, '')])->save();
            Log::channel('payments')->info('platform.autorenew.status', ['subscription' => $subscription->id, 'status' => $plan['status']]);
        }
    }

    public function refresh(SubscriptionCharge $charge): SubscriptionCharge
    {
        if ($charge->paid_at || ! $charge->gateway_order_id || ! $this->enabled()) {
            return $charge;
        }

        try {
            $order = $this->gateway->fetch($this->credentials(), $charge->gateway_order_id);
        } catch (PaymentGatewayException $exception) {
            Log::channel('payments')->warning('platform.pix.refresh_failed', ['charge' => $charge->id, 'reason' => $exception->getMessage()]);

            return $charge;
        }

        if ($order['status'] === 'paid') {
            $this->settle($charge, $order['amount'], 'pix', $charge->gateway_order_id);
        }

        return $charge->refresh();
    }

    public function syncPending(): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $pending = SubscriptionCharge::query()
            ->unpaid()
            ->whereNotNull('gateway_order_id')
            ->where('pix_expires_at', '>', now()->subHour())
            ->get();

        $pending->each(fn (SubscriptionCharge $charge) => $this->refresh($charge));

        return $pending->count();
    }

    public function notified(string $type, string $id, ?string $signature, ?string $requestId): void
    {
        if (! $this->enabled() || ! $this->gateway->validNotification($this->credentials(), $id, $signature, $requestId)) {
            Log::channel('payments')->warning('platform.notification.refused', ['type' => Str::limit($type, 40), 'enabled' => $this->enabled()]);

            return;
        }

        Log::channel('payments')->info('platform.notification.received', ['type' => Str::limit($type, 40)]);

        if (str_contains($type, 'preapproval') || str_contains($type, 'authorized_payment')) {
            try {
                $this->autoRenewNotified($type, $id);
            } catch (PaymentGatewayException $exception) {
                Log::channel('payments')->warning('platform.autorenew.fetch_failed', ['reason' => $exception->getMessage()]);
            }

            return;
        }

        try {
            $data = str_contains($type, 'payment')
                ? $this->gateway->payment($this->credentials(), $id)
                : $this->gateway->fetch($this->credentials(), $id);
        } catch (PaymentGatewayException $exception) {
            Log::channel('payments')->warning('platform.notification.fetch_failed', ['reason' => $exception->getMessage()]);

            return;
        }

        if (! preg_match('/^marcai-charge-(\d+)$/', (string) ($data['reference'] ?? ''), $match)) {
            return;
        }

        $charge = SubscriptionCharge::query()->find((int) $match[1]);

        if ($charge && $data['status'] === 'paid') {
            $this->settle($charge, (float) $data['amount'], str_contains($type, 'payment') && ($data['method'] ?? '') !== 'bank_transfer' ? 'cartao' : 'pix', $id);
        }
    }

    public function settle(SubscriptionCharge $charge, float $amount, string $via, string $paymentId): void
    {
        DB::transaction(function () use ($charge, $amount, $via, $paymentId) {
            $locked = SubscriptionCharge::query()->lockForUpdate()->find($charge->id);

            if (! $locked || $locked->paid_at) {
                return;
            }

            $locked->forceFill([
                'paid_at' => now(),
                'paid_amount' => $amount,
                'paid_via' => $via,
                'gateway_payment_id' => Str::limit($paymentId, 64, ''),
            ])->save();

            $subscription = $locked->subscription;

            if ($subscription && in_array($subscription->status, [SubscriptionStatus::Teste, SubscriptionStatus::Inadimplente], true)) {
                $subscription->update(['status' => SubscriptionStatus::Ativa]);
            }

            Log::channel('payments')->info('platform.charge.paid', ['charge' => $locked->id, 'amount' => $amount, 'via' => $via]);
        });
    }

    public function state(SubscriptionCharge $charge): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $amount = $this->amountDue($charge, $now);

        return [
            'state' => $charge->paid_at ? 'paid' : 'open',
            'mode' => 'required',
            'amount' => $amount,
            'total' => $amount,
            'remaining' => 0,
            'deposit' => false,
            'club_amount' => 0,
            'pix' => ! $charge->paid_at && $this->pixOpen($charge, $now) ? [
                'code' => $charge->pix_code,
                'qr' => QrCode::svg($charge->pix_code, 260),
                'amount' => (float) $charge->pix_amount,
                'expires_at' => $charge->pix_expires_at->toIso8601String(),
            ] : null,
        ];
    }

    public function format(SubscriptionCharge $charge): array
    {
        $tenant = $charge->tenant;
        $plan = $charge->subscription?->plan;
        $discount = ! $charge->paid_at && $this->withDiscount($charge);

        return [
            'token' => $charge->pay_token,
            'business' => $tenant?->name,
            'plan' => $plan?->name,
            'label' => $this->charges->label($charge),
            'amount' => (float) $charge->amount,
            'amount_due' => $this->amountDue($charge),
            'discount_percent' => $discount ? $this->discountPercent() : 0,
            'due_on' => BrazilianDate::date($charge->due_on),
            'annual' => $charge->cycle === BillingCycle::Anual,
            'installments' => $charge->cycle === BillingCycle::Anual ? max(1, (int) config('payments.platform.card_installments')) : 1,
            'paid' => $charge->paid_at !== null,
            'paid_at' => BrazilianDate::dateTime($charge->paid_at),
            'contact_phone' => config('app.contact_phone'),
            'auto_renew' => $charge->subscription?->auto_renew_status === 'authorized',
        ];
    }

    protected function pixOpen(SubscriptionCharge $charge, CarbonImmutable $now): bool
    {
        return $charge->pix_code && $charge->pix_expires_at && $charge->pix_expires_at->greaterThan($now);
    }

    protected function guardOpen(SubscriptionCharge $charge): void
    {
        if (! $this->enabled()) {
            throw new PaymentGatewayException('O pagamento online do Marcaí ainda não está ligado.');
        }

        if ($charge->paid_at) {
            throw new PaymentGatewayException('Esta mensalidade já está paga.');
        }
    }

    protected function cancelQuietly(string $orderId): void
    {
        try {
            $this->gateway->cancel($this->credentials(), $orderId);
        } catch (PaymentGatewayException $exception) {
            Log::channel('payments')->warning('platform.pix.cancel_failed', ['reason' => $exception->getMessage()]);
        }
    }
}
