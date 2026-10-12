<?php

namespace App\Models;

use App\Enums\OnlinePaymentStatus;
use App\Enums\PaymentGateway;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class OnlinePayment extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'appointment_id',
        'club_charge_id',
        'quote_request_id',
        'gateway',
        'external_id',
        'status',
        'amount',
        'fee',
        'net_amount',
        'pix_code',
        'expires_at',
        'paid_at',
        'synced_at',
    ];

    protected $casts = [
        'gateway' => PaymentGateway::class,
        'status' => OnlinePaymentStatus::class,
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withoutGlobalScope('tenant');
    }

    public function clubCharge(): BelongsTo
    {
        return $this->belongsTo(ClubCharge::class)->withoutGlobalScope('tenant');
    }

    public function isPending(): bool
    {
        return $this->status === OnlinePaymentStatus::Pendente;
    }

    public function isOpen(): bool
    {
        return $this->isPending() && $this->expires_at->isFuture();
    }
}
