<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'description', 'price', 'commission', 'referral_max_percent',
        'max_professionals', 'max_locations', 'active', 'sort_order',
        'pix_monthly_code', 'pix_monthly_qr', 'pix_annual_code', 'pix_annual_qr',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'commission' => 'decimal:2',
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function pixFor(\App\Enums\BillingCycle $cycle): array
    {
        $annual = $cycle === \App\Enums\BillingCycle::Anual;
        $qr = $annual ? $this->pix_annual_qr : $this->pix_monthly_qr;

        return [
            'code' => $annual ? $this->pix_annual_code : $this->pix_monthly_code,
            'qr_url' => $qr ? '/storage/'.$qr : null,
            'amount' => \App\Support\PixCode::amount($annual ? $this->pix_annual_code : $this->pix_monthly_code),
            'expected' => $this->pixAmountFor($cycle),
        ];
    }

    public function pixAmountFor(\App\Enums\BillingCycle $cycle): float
    {
        return $cycle === \App\Enums\BillingCycle::Anual
            ? round((float) $this->price * \App\Enums\BillingCycle::ANNUAL_MONTHS_PAID)
            : round((float) $this->price, 2);
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('price');
    }
}
