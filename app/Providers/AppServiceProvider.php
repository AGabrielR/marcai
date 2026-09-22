<?php

namespace App\Providers;

use App\Events\AppointmentCreated;
use App\Events\AppointmentReminder;
use App\Events\PaymentPending;
use App\Listeners\SendAppointmentPush;
use App\Listeners\SendPaymentAlertPush;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
    }

    public function boot(): void
    {
        if (request()->isSecure() || request()->header('X-Forwarded-Proto') === 'https') {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);

        Event::listen(AppointmentCreated::class, SendAppointmentPush::class);
        Event::listen(AppointmentReminder::class, SendAppointmentPush::class);
        Event::listen(PaymentPending::class, SendPaymentAlertPush::class);
    }
}
