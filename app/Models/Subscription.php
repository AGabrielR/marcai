<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subscription extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id', 'plan_id', 'partner_id', 'price', 'commission',
        'status', 'started_on', 'trial_ends_on', 'cancelled_on', 'notes', 'cycle', 'founder', 'auto_renew_id', 'auto_renew_status',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'commission' => 'decimal:2',
        'status' => SubscriptionStatus::class,
        'cycle' => \App\Enums\BillingCycle::class,
        'started_on' => 'date',
        'trial_ends_on' => 'date',
        'cancelled_on' => 'date',
        'founder' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class)->withTrashed();
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withTrashed();
    }

    public function charges(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SubscriptionCharge::class);
    }

    public function chargeAmount(): float
    {
        return ($this->cycle ?? \App\Enums\BillingCycle::Mensal)->charge((float) $this->price);
    }

    public function scopeBillable($query)
    {
        return $query->whereIn('status', [SubscriptionStatus::Ativa->value, SubscriptionStatus::Inadimplente->value]);
    }
}
