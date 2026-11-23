<?php

namespace App\Models;

use App\Enums\BillingCycle;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionCharge extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'subscription_id', 'tenant_id', 'period', 'cycle', 'amount', 'referral_tenant_id', 'due_on', 'charged_at', 'paid_at', 'paid_by_id',
        'pay_token', 'gateway_order_id', 'pix_code', 'pix_amount', 'pix_expires_at', 'paid_amount', 'paid_via', 'gateway_payment_id',
    ];

    protected $hidden = ['pay_token', 'pix_code'];

    protected $casts = [
        'cycle' => BillingCycle::class,
        'amount' => 'decimal:2',
        'due_on' => 'date',
        'charged_at' => 'datetime',
        'paid_at' => 'datetime',
        'pix_amount' => 'decimal:2',
        'pix_expires_at' => 'datetime',
        'paid_amount' => 'decimal:2',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class)->withTrashed();
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }

    public function scopeUnpaid($query)
    {
        return $query->whereNull('paid_at');
    }
}
