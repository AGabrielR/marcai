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

    protected $fillable = ['subscription_id', 'tenant_id', 'period', 'cycle', 'amount', 'due_on', 'charged_at', 'paid_at', 'paid_by_id'];

    protected $casts = [
        'cycle' => BillingCycle::class,
        'amount' => 'decimal:2',
        'due_on' => 'date',
        'charged_at' => 'datetime',
        'paid_at' => 'datetime',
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
