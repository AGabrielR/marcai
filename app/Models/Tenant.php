<?php

namespace App\Models;

use App\Enums\AnyProfessionalRule;
use App\Enums\BookingWindow;
use App\Enums\TenantMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'segment',
        'mode',
        'email',
        'phone',
        'address',
        'active',
        'is_demo',
        'referred_by_id',
        'primary_color',
        'secondary_color',
        'logo_path',
        'timezone',
        'slot_interval_minutes',
        'min_notice_minutes',
        'max_advance_days',
        'booking_window',
        'release_day',
        'release_time',
        'release_confirmation',
        'released_month',
        'release_notified_month',
        'reminder_minutes_before',
        'locations_enabled',
        'professionals_enabled',
        'any_professional_enabled',
        'any_professional_rule',
        'reviews_enabled',
        'payment_alerts_enabled',
        'payment_alert_hours',
        'delivery_enabled',
        'delivery_fee',
        'orders_per_window',
        'whatsapp_template',
        'whatsapp_templates',
        'pix_key',
        'pix_name',
        'quote_deposit_hours',
        'manual_deposit_enabled',
        'manual_deposit_percent',
        'manual_deposit_fixed',
        'manual_deposit_hours',
        'home_service_enabled',
    ];

    protected $casts = [
        'whatsapp_templates' => 'array',
        'active' => 'boolean',
        'is_demo' => 'boolean',
        'link_shared_at' => 'datetime',
        'demo_expires_on' => 'date',
        'disabled_modules' => 'array',
        'onboarding_dismissed_at' => 'datetime',
        'slot_interval_minutes' => 'integer',
        'min_notice_minutes' => 'integer',
        'max_advance_days' => 'integer',
        'booking_window' => BookingWindow::class,
        'release_day' => 'integer',
        'release_confirmation' => 'boolean',
        'released_month' => 'date',
        'release_notified_month' => 'date',
        'reminder_minutes_before' => 'integer',
        'locations_enabled' => 'boolean',
        'professionals_enabled' => 'boolean',
        'any_professional_enabled' => 'boolean',
        'any_professional_rule' => AnyProfessionalRule::class,
        'reviews_enabled' => 'boolean',
        'payment_alerts_enabled' => 'boolean',
        'payment_alert_hours' => 'integer',
        'delivery_enabled' => 'boolean',
        'delivery_fee' => 'decimal:2',
        'orders_per_window' => 'integer',
        'quote_deposit_hours' => 'integer',
        'manual_deposit_enabled' => 'boolean',
        'manual_deposit_percent' => 'integer',
        'manual_deposit_fixed' => 'decimal:2',
        'manual_deposit_hours' => 'integer',
        'home_service_enabled' => 'boolean',
        'mode' => TenantMode::class,
        'payment_gateway' => \App\Enums\PaymentGateway::class,
        'payment_credentials' => 'encrypted:array',
        'online_payment_mode' => \App\Enums\OnlinePaymentMode::class,
        'online_payment_deposit_percent' => 'integer',
        'online_payment_hold_minutes' => 'integer',
        'payment_tested_at' => 'datetime',
    ];

    protected $hidden = ['payment_credentials'];

    protected $appends = ['logo_url', 'url'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function professionals(): HasMany
    {
        return $this->hasMany(Professional::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function subscription(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    public function businessHours(): HasMany
    {
        return $this->hasMany(BusinessHour::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return str_starts_with($this->logo_path, 'http')
            ? $this->logo_path
            : '/storage/'.$this->logo_path;
    }

    public function getUrlAttribute(): string
    {
        $port = config('app.tenant_port');
        $host = $this->slug.'.'.config('app.central_domain');
        $scheme = config('app.tenant_scheme', 'http');

        return $scheme.'://'.$host.($port && ! in_array((int) $port, [80, 443], true) ? ':'.$port : '');
    }

    public function referrer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_id');
    }

    public function referrals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'referred_by_id');
    }

    public function scopeCounted($query)
    {
        return $query->where('is_demo', false);
    }

    public function isProspectDemo(): bool
    {
        return $this->is_demo && $this->demo_expires_on !== null;
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function usesModule(string $key): bool
    {
        if ($key === 'reviews') {
            return (bool) $this->reviews_enabled;
        }

        return ! in_array($key, $this->disabled_modules ?? [], true);
    }

    public function usesLocations(): bool
    {
        return $this->locations_enabled;
    }

    public function usesHomeService(): bool
    {
        return (bool) $this->home_service_enabled && ! $this->sellsProducts();
    }

    public function allowsAnyProfessional(): bool
    {
        return $this->usesProfessionals() && ($this->any_professional_enabled ?? true);
    }

    public function anyProfessionalRule(): AnyProfessionalRule
    {
        return $this->any_professional_rule ?? AnyProfessionalRule::MenosNoDia;
    }

    public function usesProfessionals(): bool
    {
        return (bool) $this->professionals_enabled;
    }

    public function usesReviews(): bool
    {
        return $this->reviews_enabled;
    }

    public function sellsProducts(): bool
    {
        return $this->mode === TenantMode::Produtos;
    }

    public function usesDelivery(): bool
    {
        return $this->sellsProducts() && $this->delivery_enabled;
    }

    public function windowCapacity(): ?int
    {
        if (! $this->sellsProducts()) {
            return null;
        }

        return max(0, (int) $this->orders_per_window);
    }

    public function labels(): array
    {
        return $this->mode->labels();
    }

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = \App\Support\Phone::format($value);
    }
}
