<?php

namespace App\Services;

use App\Enums\AnnouncementAudience;
use App\Enums\BillingCycle;
use App\Models\Announcement;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ChargeService
{
    public function __construct(protected AnnouncementService $announcements) {}

    public function send(User $admin, Tenant $tenant): Announcement
    {
        $subscription = $tenant->subscription;
        $plan = $subscription?->plan;

        if (! $subscription || ! $plan) {
            throw ValidationException::withMessages(['charge' => 'Este cliente não tem plano contratado.']);
        }

        $cycle = $subscription->cycle ?? BillingCycle::Mensal;
        $pix = $plan->pixFor($cycle);
        $qrPath = $cycle === BillingCycle::Anual ? $plan->pix_annual_qr : $plan->pix_monthly_qr;
        $online = app(PlatformPaymentService::class);

        if (! $online->enabled() && ! $pix['code'] && ! $qrPath) {
            throw ValidationException::withMessages([
                'charge' => 'Cadastre antes o Pix '.mb_strtolower($cycle->label()).' do plano '.$plan->name.' (Planos → Pix de cobrança).',
            ]);
        }

        if ($this->announcements->recipientsFor(null, AnnouncementAudience::Donos, ['only_tenant_id' => $tenant->id])->isEmpty()) {
            throw ValidationException::withMessages(['charge' => 'Este negócio não tem dono com acesso ativo para receber a cobrança.']);
        }

        $charges = app(SubscriptionChargeService::class);
        $charges->generateCurrent();
        $charge = $charges->pendingFor($subscription);

        if (! $charge) {
            $free = $charges->stateFor($subscription)['free_until'];

            throw ValidationException::withMessages([
                'charge' => $free
                    ? 'Este cliente está no mês grátis até '.$free.'. A primeira mensalidade aparece no mês em que ela vence.'
                    : 'Não há mensalidade em aberto para este cliente.',
            ]);
        }

        $amount = $charges->money((float) $charge->amount);
        $title = $charges->label($charge).' do Marcaí';
        $due = \App\Support\BrazilianDate::date($charge->due_on);

        if ($online->enabled()) {
            $url = $online->linkFor($charge);
            $discount = $online->withDiscount($charge) ? $online->discountPercent() : 0;

            $announcement = $this->announcements->publish($admin, null, [
                'title' => $title,
                'body' => "Olá! Segue a sua assinatura do Marcaí.\n\n"
                    .'Plano: '.$plan->name.' ('.mb_strtolower($cycle->label()).")\n"
                    .'Valor: '.$amount."\n"
                    .'Vencimento: '.$due."\n\n"
                    .($discount > 0 ? 'Pagando até o vencimento, você ganha '.rtrim(rtrim(number_format($discount, 1, ',', ''), '0'), ',').'% de desconto: '.$charges->money($online->amountDue($charge)).".\n\n" : '')
                    .'Toque em "Pagar a assinatura" para pagar pelo Pix, com confirmação na hora'
                    .($cycle === BillingCycle::Anual ? ', ou no cartão em até '.max(1, (int) config('payments.platform.card_installments')).'x.' : ', ou no cartão.')."\n\n"
                    .'Qualquer dúvida, é só chamar '.config('app.contact_name').' no WhatsApp: '.config('app.contact_phone').'.',
                'audience' => AnnouncementAudience::Donos->value,
                'only_tenant_id' => $tenant->id,
                'highlight' => true,
                'link_url' => $url,
                'link_label' => 'Pagar a assinatura',
            ]);

            $charges->markCharged($charge);

            return $announcement;
        }

        $how = array_filter([
            $pix['code'] ? 'Toque em "Copiar código Pix" e cole no app do seu banco, na opção Pix copia e cola.' : null,
            $qrPath ? 'Se preferir, leia o QR code da imagem abaixo pelo app do banco.' : null,
        ]);

        $body = "Olá! Segue o Pix da sua assinatura do Marcaí.\n\n"
            .'Plano: '.$plan->name.' ('.mb_strtolower($cycle->label()).")\n"
            .'Valor: '.$amount."\n"
            .'Vencimento: '.$due."\n\n"
            .implode("\n", $how)."\n\n"
            ."O pagamento até o vencimento mantém o seu painel e a sua página de agendamento no ar.\n\n"
            .'Qualquer dúvida, é só chamar '.config('app.contact_name').' no WhatsApp: '.config('app.contact_phone').'.';

        $attachments = [];

        if ($qrPath && Storage::disk('public')->exists($qrPath)) {
            $absolute = Storage::disk('public')->path($qrPath);
            $attachments[] = new UploadedFile($absolute, 'qrcode-pix.'.pathinfo($absolute, PATHINFO_EXTENSION), mime_content_type($absolute) ?: null, null, true);
        }

        $announcement = $this->announcements->publish($admin, null, [
            'title' => $title,
            'body' => $body,
            'audience' => AnnouncementAudience::Donos->value,
            'only_tenant_id' => $tenant->id,
            'highlight' => true,
            'copy_text' => $pix['code'],
            'copy_label' => 'Copiar código Pix',
            'attachments' => $attachments,
        ]);

        $charges->markCharged($charge);

        return $announcement;
    }
}
