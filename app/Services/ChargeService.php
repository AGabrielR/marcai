<?php

namespace App\Services;

use App\Enums\AnnouncementAudience;
use App\Enums\BillingCycle;
use App\Models\Announcement;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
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

        if (! $pix['code'] && ! $qrPath) {
            throw ValidationException::withMessages([
                'charge' => 'Cadastre antes o Pix '.mb_strtolower($cycle->label()).' do plano '.$plan->name.' (Planos → Pix de cobrança).',
            ]);
        }

        if ($this->announcements->recipientsFor(null, AnnouncementAudience::Donos, ['only_tenant_id' => $tenant->id])->isEmpty()) {
            throw ValidationException::withMessages(['charge' => 'Este negócio não tem dono com acesso ativo para receber a cobrança.']);
        }

        $amount = 'R$ '.number_format($subscription->chargeAmount(), 2, ',', '.');
        $title = $cycle === BillingCycle::Anual
            ? 'Pagamento da assinatura anual do Marcaí'
            : 'Pagamento da assinatura do Marcaí · '.PayoutService::periodLabel(CarbonImmutable::now(config('app.timezone'))->format('Y-m'));

        $how = array_filter([
            $pix['code'] ? 'Toque em "Copiar código Pix" e cole no app do seu banco, na opção Pix copia e cola.' : null,
            $qrPath ? 'Se preferir, leia o QR code da imagem abaixo pelo app do banco.' : null,
        ]);

        $body = "Olá! Segue o Pix da sua assinatura do Marcaí.\n\n"
            .'Plano: '.$plan->name.' ('.mb_strtolower($cycle->label()).")\n"
            .'Valor: '.$amount."\n\n"
            .implode("\n", $how)."\n\n"
            .'Qualquer dúvida, é só chamar '.config('app.contact_name').' no WhatsApp: '.config('app.contact_phone').'.';

        $attachments = [];

        if ($qrPath && Storage::disk('public')->exists($qrPath)) {
            $absolute = Storage::disk('public')->path($qrPath);
            $attachments[] = new UploadedFile($absolute, 'qrcode-pix.'.pathinfo($absolute, PATHINFO_EXTENSION), mime_content_type($absolute) ?: null, null, true);
        }

        return $this->announcements->publish($admin, null, [
            'title' => $title,
            'body' => $body,
            'audience' => AnnouncementAudience::Donos->value,
            'only_tenant_id' => $tenant->id,
            'highlight' => true,
            'copy_text' => $pix['code'],
            'copy_label' => 'Copiar código Pix',
            'attachments' => $attachments,
        ]);
    }
}
