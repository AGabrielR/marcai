<?php

namespace App\Support;

use App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AuditRules
{
    public const EXCLUDED = [
        Models\AccessLog::class,
        Models\ErrorReport::class,
        Models\TelegramNotice::class,
        Models\FunnelDaily::class,
        Models\ProspectView::class,
        Models\PushSubscription::class,
        Models\CustomerDevice::class,
        Models\AnnouncementRecipient::class,
        Models\AssistantMessage::class,
    ];

    public const IGNORED = [
        'id', 'created_at', 'updated_at', 'deleted_at', 'last_seen_at', 'last_used_at', 'reminded_at',
        'demo_views', 'demo_first_viewed_at', 'demo_last_viewed_at', 'shortcut_link_version',
        'path', 'mime', 'size', 'position', 'email_verified_at', 'prospect_messages', 'customer_device_id',
    ];

    public const SECRET = ['password', 'remember_token', 'token_hash', 'phone_hash', 'instagram_hash', 'pix_monthly_code', 'pix_annual_code', 'payment_credentials', 'pix_code', 'pay_token'];

    public const PERSONAL = [
        'customer_name', 'customer_phone', 'customer_email', 'delivery_address', 'notes', 'email', 'phone', 'whatsapp',
        'pix_key', 'pix_name', 'author_name', 'comment', 'address', 'owner_phone', 'cancellation_reason',
    ];

    public const FULLY_PERSONAL = [Models\Customer::class];

    public const OWNER_TYPES = [
        'Appointment', 'AppointmentItem', 'AppointmentSeries', 'BusinessHour', 'ClubCharge', 'ClubMembership', 'ClubPlan',
        'ClubStandingOrder', 'ClubStandingOrderItem', 'Customer', 'Location', 'Professional', 'Promotion', 'Review',
        'ScheduleBlock', 'Service', 'Tenant', 'User', 'Announcement', 'AnnouncementAttachment', 'QuoteRequest', 'QuoteAttachment', 'ServiceArea',
    ];

    public const PERSONAL_BY_MODEL = [
        Models\QuoteRequest::class => ['description', 'details', 'reply', 'draft_note', 'draft_feedback'],
        Models\QuoteAttachment::class => ['original_name'],
    ];

    public const TYPES = [
        'Appointment' => 'Agendamento',
        'AppointmentItem' => 'Item do pedido',
        'AppointmentSeries' => 'Série de agendamentos',
        'BusinessHour' => 'Horário de funcionamento',
        'ClubCharge' => 'Mensalidade da assinatura',
        'ClubMembership' => 'Assinatura',
        'ClubPlan' => 'Plano de assinatura',
        'ClubStandingOrder' => 'Pedido fixo',
        'ClubStandingOrderItem' => 'Item do pedido fixo',
        'CommissionTier' => 'Faixa de comissão',
        'Customer' => 'Cliente',
        'Location' => 'Local',
        'ServiceArea' => 'Região de atendimento',
        'Partner' => 'Parceiro',
        'PartnerPayout' => 'Repasse',
        'Plan' => 'Plano',
        'PlatformCost' => 'Custo da plataforma',
        'Professional' => 'Profissional',
        'Promotion' => 'Promoção',
        'Prospect' => 'Contato da prospecção',
        'ProspectOptOut' => 'Bloqueio de contato',
        'Review' => 'Avaliação',
        'ScheduleBlock' => 'Bloqueio de agenda',
        'Service' => 'Serviço',
        'Subscription' => 'Assinatura',
        'SubscriptionChangeRequest' => 'Pedido de aprovação',
        'SubscriptionCharge' => 'Mensalidade',
        'Tenant' => 'Negócio',
        'User' => 'Usuário',
        'Announcement' => 'Comunicado',
        'AnnouncementAttachment' => 'Anexo de comunicado',
        'QuoteRequest' => 'Pedido de orçamento',
        'QuoteAttachment' => 'Arquivo do orçamento',
    ];

    public const PRODUCT_TYPES = [
        'Appointment' => 'Pedido',
        'Service' => 'Produto',
    ];

    public const FIELDS = [
        'status' => 'situação',
        'active' => 'ativo',
        'price' => 'preço',
        'scheduled_date' => 'data',
        'start_time' => 'início',
        'end_time' => 'fim',
        'paid_at' => 'pago em',
        'payment_method' => 'forma de pagamento',
        'charged_at' => 'cobrado em',
        'slots' => 'duração em blocos',
        'sort_order' => 'ordem',
        'professional_id' => 'profissional',
        'location_id' => 'local',
        'service_id' => 'serviço',
        'customer_id' => 'cliente',
        'tenant_id' => 'negócio',
        'user_id' => 'pessoa',
        'plan_id' => 'plano',
        'partner_id' => 'parceiro',
        'weekday' => 'dia da semana',
        'opens_at' => 'abre às',
        'closes_at' => 'fecha às',
        'starts_on' => 'começa em',
        'ends_on' => 'termina em',
        'starts_at' => 'das',
        'ends_at' => 'até',
        'quantity' => 'quantidade',
        'discount' => 'desconto',
        'club_amount' => 'pago pela assinatura',
        'image_path' => 'foto',
        'logo_path' => 'logo',
        'primary_color' => 'cor principal',
        'secondary_color' => 'cor secundária',
        'niche' => 'segmento',
        'fulfillment' => 'recebimento',
        'channel' => 'origem',
        'amount' => 'valor',
        'period' => 'mês',
        'due_on' => 'vencimento',
        'cycle' => 'ciclo',
        'role' => 'papel',
        'title' => 'título',
        'body' => 'texto',
        'mode' => 'modo',
        'is_demo' => 'demonstração',
        'demo_expires_on' => 'página no ar até',
        'disabled_modules' => 'módulos desligados',
        'trial_ends_on' => 'mês grátis até',
        'started_on' => 'início',
        'commission' => 'comissão',
        'next_follow_up_on' => 'retomar em',
        'follow_ups' => 'retomadas',
        'contacted_at' => 'primeiro contato',
        'last_contact_at' => 'último contato',
        'tested_at' => 'testou em',
        'segment' => 'segmento',
        'referred_by_id' => 'indicado por',
        'timezone' => 'fuso horário',
        'slot_interval_minutes' => 'intervalo da agenda (min)',
        'min_notice_minutes' => 'antecedência mínima (min)',
        'max_advance_days' => 'agenda aberta até (dias)',
        'reminder_minutes_before' => 'lembrete antes (min)',
        'locations_enabled' => 'usa locais',
        'professionals_enabled' => 'usa profissionais',
        'reviews_enabled' => 'avaliações ligadas',
        'payment_alerts_enabled' => 'aviso de pagamento ligado',
        'payment_alert_hours' => 'aviso de pagamento depois de (h)',
        'delivery_enabled' => 'faz entrega',
        'delivery_fee' => 'taxa de entrega',
        'orders_per_window' => 'pedidos por janela',
        'whatsapp_template' => 'mensagem do WhatsApp',
        'link_shared_at' => 'link divulgado em',
        'onboarding_dismissed_at' => 'primeiros passos escondidos em',
        'description' => 'descrição',
        'reference' => 'referência',
        'club_membership_id' => 'assinatura',
        'club_standing_order_id' => 'pedido fixo',
        'promotion_id' => 'promoção',
        'series_id' => 'série',
        'code' => 'código',
        'appointment_id' => 'agendamento',
        'unit_price' => 'preço unitário',
        'club_quantity' => 'quantidade pela assinatura',
        'total' => 'total',
        'frequency' => 'repetição',
        'occurrences' => 'vezes',
        'uses_per_cycle' => 'usos por mês',
        'includes_delivery' => 'inclui entrega',
        'weekdays' => 'dias da semana',
        'club_plan_id' => 'plano de assinatura',
        'cancelled_at' => 'cancelado em',
        'cancellation_reason' => 'motivo do cancelamento',
        'period_start' => 'início do período',
        'period_end' => 'fim do período',
        'discount_type' => 'tipo de desconto',
        'discount_value' => 'valor do desconto',
        'applies_by' => 'vale para',
        'max_uses' => 'limite de usos',
        'author' => 'quem avaliou',
        'ease_score' => 'nota de praticidade',
        'system_score' => 'nota do sistema',
        'features_score' => 'nota das funcionalidades',
        'reason' => 'motivo',
        'author_id' => 'autor',
        'audience' => 'público',
        'link_url' => 'link',
        'link_label' => 'texto do link',
        'highlight' => 'destaque',
        'published_at' => 'publicado em',
        'copy_text' => 'texto para copiar',
        'copy_label' => 'botão de copiar',
        'announcement_id' => 'comunicado',
        'original_name' => 'arquivo',
        'max_professionals' => 'pessoas',
        'max_locations' => 'unidades',
        'pix_monthly_qr' => 'QR do Pix mensal',
        'pix_annual_qr' => 'QR do Pix anual',
        'referral_max_percent' => 'teto de indicação (%)',
        'document' => 'documento',
        'details' => 'detalhes',
        'paid_by_id' => 'marcado como pago por',
        'category' => 'categoria',
        'recurrence' => 'recorrência',
        'cancelled_on' => 'cancelado em',
        'subscription_id' => 'assinatura',
        'requested_by_id' => 'pedido por',
        'reviewed_by_id' => 'analisado por',
        'changes' => 'mudanças pedidas',
        'note' => 'observação',
        'reviewed_at' => 'analisado em',
        'min_clients' => 'clientes a partir de',
        'percent' => 'percentual',
        'demo_tenant_id' => 'página de demonstração',
        'source' => 'origem',
        'uses_other_system' => 'usa outro sistema',
        'whatsapp_invalid' => 'sem WhatsApp',
        'quote_form' => 'pede orçamento',
        'quote_request_id' => 'pedido de orçamento',
        'duration_minutes' => 'duração da sessão (min)',
        'sessions' => 'sessões',
        'reply' => 'recado',
        'responded_at' => 'respondido em',
        'responded_by_id' => 'respondido por',
        'valid_until' => 'válido até',
        'preferred_days' => 'dias preferidos',
        'kind' => 'tipo',
        'deposit' => 'sinal',
        'deposit_due_at' => 'prazo do sinal',
        'deposit_sent_at' => 'comprovante enviado em',
        'deposit_refused_at' => 'sinal não encontrado em',
        'deposit_paid_at' => 'sinal confirmado em',
        'deposit_confirmed_by_id' => 'sinal confirmado por',
        'deposit_paid' => 'sinal pago',
        'quote_deposit_hours' => 'prazo do sinal (h)',
        'needs_draft' => 'manda rascunho',
        'draft_note' => 'recado do rascunho',
        'draft_sent_at' => 'rascunho enviado em',
        'draft_feedback' => 'ajuste pedido',
        'draft_feedback_at' => 'ajuste pedido em',
        'draft_approved_at' => 'rascunho aprovado em',
        'travel_minutes' => 'tempo para chegar (min)',
        'fee' => 'taxa',
        'home_service_enabled' => 'atende a domicílio',
        'place' => 'onde é feito',
        'service_area_id' => 'região',
        'travel_slots' => 'blocos de deslocamento',
    ];

    public static function audits(Model $model): bool
    {
        return ! in_array($model::class, self::EXCLUDED, true) && ! $model instanceof \App\Models\AuditLog;
    }

    public static function type(Model $model): string
    {
        return class_basename($model);
    }

    public static function typeLabel(string $type, bool $products = false): string
    {
        return ($products ? self::PRODUCT_TYPES[$type] ?? null : null) ?? self::TYPES[$type] ?? Str::headline($type);
    }

    public static function fieldLabel(string $field): string
    {
        $label = self::FIELDS[$field] ?? trans('validation.attributes.'.$field);

        if ($label === 'validation.attributes.'.$field) {
            $label = str_replace('_', ' ', Str::before($field, '_id'));
        }

        return Str::ucfirst($label);
    }

    public static function mask(Model $model, string $field): ?string
    {
        if (in_array($field, self::SECRET, true)) {
            return '(oculto)';
        }

        if (in_array($field, self::PERSONAL, true) || in_array($model::class, self::FULLY_PERSONAL, true) || in_array($field, self::PERSONAL_BY_MODEL[$model::class] ?? [], true)) {
            return '(dado pessoal)';
        }

        return null;
    }

    public static function label(Model $model): string
    {
        return match (true) {
            $model instanceof Models\Appointment => 'de '.BrazilianDate::date($model->scheduled_date).($model->start_time ? ' às '.substr((string) $model->start_time, 0, 5) : ''),
            $model instanceof Models\Customer, $model instanceof Models\QuoteRequest, $model instanceof Models\QuoteAttachment => '#'.$model->getKey(),
            $model instanceof Models\BusinessHour => (($model->weekday instanceof \App\Enums\Weekday ? $model->weekday : \App\Enums\Weekday::tryFrom((int) $model->getRawOriginal('weekday', $model->getAttributes()['weekday'] ?? 0)))?->label() ?? '').' '.substr((string) $model->opens_at, 0, 5).'–'.substr((string) $model->closes_at, 0, 5),
            $model instanceof Models\SubscriptionCharge => (string) $model->period,
            default => (string) ($model->getAttribute('name') ?? $model->getAttribute('title') ?? $model->getAttribute('original_name') ?? $model->getAttribute('code') ?? '#'.$model->getKey()),
        };
    }
}
