<?php

namespace App\Providers;

use App\Events\AppointmentCreated;
use App\Events\AppointmentReminder;
use App\Events\ClubAlert;
use App\Events\PaymentPending;
use App\Events\QuoteAlert;
use App\Listeners\SendAppointmentPush;
use App\Listeners\SendClubAlertPush;
use App\Listeners\SendPaymentAlertPush;
use App\Listeners\SendQuoteAlertPush;
use App\Services\AuditService;
use App\Support\Phone;
use App\Services\SetupAssistantService;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public const ROUTE_LIMITS = [
        'public-page' => 60,
        'public-lookup' => 120,
        'public-device' => 20,
        'promotion-quote' => 30,
        'review-submit' => 10,
        'deploy-request' => 6,
        'payment-start' => 10,
        'payment-webhook' => 120,
    ];

    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(AuditService::class);
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        Event::listen(AppointmentCreated::class, SendAppointmentPush::class);
        Event::listen(AppointmentCreated::class, \App\Listeners\MarkProspectTested::class);
        Event::listen(AppointmentReminder::class, SendAppointmentPush::class);
        Event::listen(PaymentPending::class, SendPaymentAlertPush::class);
        Event::listen(ClubAlert::class, SendClubAlertPush::class);
        Event::listen(\App\Events\PixReceived::class, \App\Listeners\SendPixReceivedPush::class);
        Event::listen(QuoteAlert::class, SendQuoteAlertPush::class);

        Event::listen(['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *', 'eloquent.restored: *'], function (string $name, array $payload) {
            if (($payload[0] ?? null) instanceof Model) {
                app(AuditService::class)->handle(Str::between($name, 'eloquent.', ':'), $payload[0]);
            }
        });
        Queue::before(fn (JobProcessing $event) => AuditService::startJob($event->job->resolveName()));
        Queue::after(fn () => AuditService::endJob());
        Queue::failing(fn () => AuditService::endJob());
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => AuditService::startCommand($event->command));
        Event::listen(CommandFinished::class, fn () => AuditService::endCommand());

        foreach (self::ROUTE_LIMITS as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by(implode(':', [
                $name,
                (string) $request->route()?->getName(),
                app(TenantContext::class)->current()?->id ?? 0,
                $request->user()?->id ? 'user-'.$request->user()->id : $request->ip(),
            ])));
        }

        RateLimiter::for('browser-errors', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('funnel', fn (Request $request) => Limit::perMinute(20)->by('funnel:'.$request->session()->getId()));
        RateLimiter::for('free-page', fn (Request $request) => [
            Limit::perHour(3)->by('free-page:hour:'.$request->ip())->response(fn () => back()->withErrors([
                'name' => 'Muitos pedidos seguidos daqui. Tente de novo mais tarde ou fale com a gente no WhatsApp.',
            ])),
            Limit::perDay(6)->by('free-page:day:'.$request->ip())->response(fn () => back()->withErrors([
                'name' => 'Muitos pedidos seguidos daqui. Tente de novo amanhã ou fale com a gente no WhatsApp.',
            ])),
        ]);
        RateLimiter::for('setup-assistant', function (Request $request) {
            $tenantId = app(TenantContext::class)->current()?->id ?? 0;
            $refuse = fn () => back()->withErrors(['text' => 'Você já usou o preenchimento automático várias vezes hoje. Tente amanhã ou cadastre pelo formulário.']);

            return [
                Limit::perMinute(3)->by('setup-assistant:minute:'.$tenantId)->response($refuse),
                Limit::perDay(SetupAssistantService::DAILY_LIMIT)->by('setup-assistant:day:'.$tenantId)->response($refuse),
            ];
        });
        RateLimiter::for('presence', fn (Request $request) => Limit::perMinute(30)->by('presence:'.$request->session()->getId()));

        RateLimiter::for('quote-request', function (Request $request) {
            $refuse = fn () => back()->withErrors([
                'description' => 'Muitos pedidos seguidos daqui. Espere um pouco e tente de novo.',
            ]);
            $tenantId = app(TenantContext::class)->current()?->id ?? 0;

            return [
                Limit::perHour(5)->by('quote-ip:'.$tenantId.':'.$request->ip())->response($refuse),
                Limit::perDay(15)->by('quote-ip-day:'.$tenantId.':'.$request->ip())->response($refuse),
            ];
        });

        RateLimiter::for('quote-action', function (Request $request) {
            $name = (string) $request->route()?->getName();
            $field = match ($name) {
                'quote.book' => 'start_time',
                'quote.receipt' => 'receipt',
                default => 'feedback',
            };
            $refuse = fn () => back()->withErrors([$field => 'Muitas tentativas seguidas. Espere um pouco e tente de novo.']);
            $code = (string) $request->route('code');

            return [
                Limit::perMinute(10)->by('quote-action:'.$name.':'.$code.':'.$request->ip())->response($refuse),
                Limit::perHour(30)->by('quote-action-hour:'.$name.':'.$code.':'.$request->ip())->response($refuse),
            ];
        });

        RateLimiter::for('public-booking', function (Request $request) {
            $refuse = fn () => back()->withErrors([
                'start_time' => 'Muitos agendamentos seguidos daqui. Espere alguns minutos e tente de novo.',
            ]);
            $tenantId = app(TenantContext::class)->current()?->id ?? 0;
            $phone = Phone::normalize((string) $request->input('customer_phone')) ?? 'sem-telefone';

            return [
                Limit::perMinutes(10, 8)->by('booking-ip:'.$tenantId.':'.$request->ip())->response($refuse),
                Limit::perDay(30)->by('booking-ip-day:'.$tenantId.':'.$request->ip())->response($refuse),
                Limit::perHour(5)->by('booking-phone:'.$tenantId.':'.$phone)->response($refuse),
            ];
        });
    }
}
