<?php

namespace App\Http\Controllers\Panel;

use App\Http\Requests\Settings\UpdateModulesRequest;
use App\Support\TenantModules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appearance\UpdateAppearanceRequest;
use App\Http\Requests\BusinessHour\SyncBusinessHoursRequest;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Services\BusinessHourService;
use App\Services\TenantService;
use App\Support\WhatsAppMessage;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected TenantService $tenants,
        protected BusinessHourService $businessHours,
    ) {}

    public function edit(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Settings/Edit', [
            'settings' => [
                'slot_interval_minutes' => $tenant->slot_interval_minutes,
                'min_notice_minutes' => $tenant->min_notice_minutes,
                'max_advance_days' => $tenant->max_advance_days,
                'booking_window' => ($tenant->booking_window ?? \App\Enums\BookingWindow::Movel)->value,
                'release_day' => $tenant->release_day ?? 20,
                'release_time' => substr((string) ($tenant->release_time ?: '09:00'), 0, 5),
                'release_confirmation' => (bool) $tenant->release_confirmation,
                'reminder_minutes_before' => $tenant->reminder_minutes_before,
                'locations_enabled' => $tenant->locations_enabled,
                'professionals_enabled' => $tenant->professionals_enabled,
                'any_professional_enabled' => $tenant->any_professional_enabled ?? true,
                'any_professional_rule' => $tenant->anyProfessionalRule()->value,
                'payment_alerts_enabled' => $tenant->payment_alerts_enabled,
                'payment_alert_hours' => $tenant->payment_alert_hours,
                'orders_per_window' => $tenant->orders_per_window,
                'delivery_enabled' => $tenant->delivery_enabled,
                'delivery_fee' => $tenant->delivery_fee === null ? null : (float) $tenant->delivery_fee,
                'sells_products' => $tenant->sellsProducts(),
                'whatsapp_template' => WhatsAppMessage::templateFor($tenant),
                'timezone' => $tenant->timezone,
                'phone' => $tenant->phone,
                'address' => $tenant->address,
            ],
            'deposit' => [
                'manual_deposit_enabled' => (bool) $tenant->manual_deposit_enabled,
                'manual_deposit_type' => (float) $tenant->manual_deposit_fixed > 0 ? 'fixed' : 'percent',
                'manual_deposit_percent' => $tenant->manual_deposit_percent ?: 30,
                'manual_deposit_fixed' => $tenant->manual_deposit_fixed !== null ? (float) $tenant->manual_deposit_fixed : null,
                'manual_deposit_hours' => $tenant->manual_deposit_hours ?: 2,
                'pix_key' => $tenant->pix_key,
                'pix_name' => $tenant->pix_name,
                'hours_options' => \App\Services\DepositService::HOURS,
                'online_active' => app(\App\Services\OnlinePaymentService::class)->mode($tenant) !== \App\Enums\OnlinePaymentMode::Desligado,
            ],
            'modules' => TenantModules::options($tenant),
            'anyProfessionalRules' => \App\Enums\AnyProfessionalRule::options(),
            'bookingWindows' => \App\Enums\BookingWindow::options(),
            'bookingRelease' => $this->releaseStatus($tenant),
            'appearance' => [
                'primary_color' => $tenant->primary_color,
                'secondary_color' => $tenant->secondary_color,
                'logo_url' => $tenant->logo_url,
            ],
            'businessHours' => $this->businessHours->groupedByWeekday($tenant),
            'whatsappExample' => WhatsAppMessage::exampleValues($tenant),
            'whatsappMessages' => \App\Support\WhatsAppTemplates::forSettings($tenant, \App\Models\Service::query()->whereNotNull('quote_form')->exists()),
            'whatsappPlaceholders' => collect(WhatsAppMessage::placeholdersFor($tenant))
                ->map(fn (string $label, string $token) => ['token' => $token, 'label' => $label])
                ->values(),
            'onlinePayment' => app(\App\Services\OnlinePaymentService::class)->settings($tenant),
            'homeService' => $tenant->sellsProducts() ? null : [
                'enabled' => (bool) $tenant->home_service_enabled,
                'interval' => (int) $tenant->slot_interval_minutes,
                'areas' => app(\App\Services\ServiceAreaService::class)->getAll()
                    ->map(fn ($area) => app(\App\Services\ServiceAreaService::class)->format($area, (int) $tenant->slot_interval_minutes))
                    ->values(),
            ],
            'locationsCount' => $tenant->locations()->where('active', true)->count(),
            'professionalsCount' => $tenant->professionals()->where('active', true)->count(),
            'timezones' => [
                'America/Sao_Paulo',
                'America/Bahia',
                'America/Fortaleza',
                'America/Manaus',
                'America/Cuiaba',
                'America/Belem',
                'America/Recife',
                'America/Rio_Branco',
            ],
        ]);
    }

    public function updateSettings(UpdateSettingsRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        $this->tenants->update($tenant, $request->validated());

        return back()->with('success', 'Configurações atualizadas com sucesso.');
    }

    public function openAgenda(): RedirectResponse
    {
        $month = $this->tenants->openNextMonth($this->context->currentOrFail());

        return back()->with('success', $month ? "Agenda de {$month} aberta para os clientes." : 'A agenda já está aberta.');
    }

    public function updateModules(UpdateModulesRequest $request): RedirectResponse
    {
        $this->tenants->updateModules($this->context->currentOrFail(), $request->validated('modules'));

        return back()->with('success', 'Módulos atualizados.');
    }

    public function updateHours(SyncBusinessHoursRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        $this->businessHours->sync($tenant, $request->validated()['days']);

        return back()->with('success', 'Horários de funcionamento atualizados.');
    }

    public function updateAppearance(UpdateAppearanceRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        $this->tenants->updateAppearance(
            $tenant,
            [
                'primary_color' => $request->input('primary_color'),
                'secondary_color' => $request->input('secondary_color'),
            ],
            $request->file('logo'),
            $request->boolean('remove_logo'),
        );

        return back()->with('success', 'Aparência atualizada com sucesso.');
    }

    protected function releaseStatus($tenant): array
    {
        $release = \App\Support\BookingRelease::for($tenant);

        return [
            'notice' => $release->notice,
            'month' => $release->closedMonthName(),
            'open_until' => \App\Support\BrazilianDate::date(\Carbon\CarbonImmutable::parse($release->lastOpen)),
            'timezone_label' => \App\Support\DisplayTimezone::label($tenant->timezone ?: config('app.timezone')),
            'other_clock' => \App\Support\DisplayTimezone::current() !== ($tenant->timezone ?: config('app.timezone')),
        ];
    }
}
