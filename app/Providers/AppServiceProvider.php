<?php

namespace App\Providers;

use App\Events\AppointmentCreated;
use App\Events\AppointmentReminder;
use App\Events\ClubAlert;
use App\Events\PaymentPending;
use App\Listeners\SendAppointmentPush;
use App\Listeners\SendClubAlertPush;
use App\Listeners\SendPaymentAlertPush;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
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
        Vite::prefetch(concurrency: 3);

        Event::listen(AppointmentCreated::class, SendAppointmentPush::class);
        Event::listen(AppointmentReminder::class, SendAppointmentPush::class);
        Event::listen(PaymentPending::class, SendPaymentAlertPush::class);
        Event::listen(ClubAlert::class, SendClubAlertPush::class);

        RateLimiter::for('browser-errors', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
