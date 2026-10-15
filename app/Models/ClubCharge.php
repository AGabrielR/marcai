<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClubCharge extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'club_membership_id',
        'period_start',
        'period_end',
        'amount',
        'paid_at',
        'payment_method',
        'charged_at',
        'renewal_alerted_at',
        'pay_token',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'payment_method' => PaymentMethod::class,
        'charged_at' => 'datetime',
        'renewal_alerted_at' => 'datetime',
    ];

    public function membership(): BelongsTo
    {
        return $this->belongsTo(ClubMembership::class, 'club_membership_id')->withoutGlobalScope('tenant')->withTrashed();
    }

    public function scopeUnpaid($query)
    {
        return $query->whereNull('paid_at');
    }
}
