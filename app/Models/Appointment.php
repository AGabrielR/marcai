<?php

namespace App\Models;

use App\Enums\BookingChannel;
use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const DUE_SQL = 'price - COALESCE(club_amount, 0)';

    public const CHARGE_SQL = 'price - COALESCE(club_amount, 0) - COALESCE(deposit_paid, 0)';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'customer_unsure',
        'customer_device_id',
        'club_membership_id',
        'club_charge_id',
        'club_amount',
        'deposit_paid',
        'deposit_requested',
        'deposit_due_at',
        'deposit_sent_at',
        'deposit_refused_at',
        'payment_due_at',
        'service_area_id',
        'travel_slots',
        'club_standing_order_id',
        'promotion_id',
        'discount',
        'service_id',
        'location_id',
        'professional_id',
        'auto_assigned',
        'series_id',
        'quote_request_id',
        'fulfillment',
        'delivery_address',
        'delivery_fee',
        'code',
        'customer_name',
        'customer_phone',
        'customer_email',
        'scheduled_date',
        'start_time',
        'end_time',
        'slots',
        'price',
        'status',
        'channel',
        'paid_at',
        'payment_method',
        'charged_at',
        'notes',
        'reminded_at',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'slots' => 'integer',
        'price' => 'decimal:2',
        'status' => AppointmentStatus::class,
        'channel' => BookingChannel::class,
        'paid_at' => 'datetime',
        'customer_unsure' => 'boolean',
        'payment_method' => PaymentMethod::class,
        'charged_at' => 'datetime',
        'reminded_at' => 'datetime',
        'fulfillment' => FulfillmentType::class,
        'delivery_fee' => 'decimal:2',
        'discount' => 'decimal:2',
        'club_amount' => 'decimal:2',
        'deposit_paid' => 'decimal:2',
        'payment_due_at' => 'datetime',
        'deposit_requested' => 'decimal:2',
        'deposit_due_at' => 'datetime',
        'deposit_sent_at' => 'datetime',
        'deposit_refused_at' => 'datetime',
        'travel_slots' => 'integer',
        'auto_assigned' => 'boolean',
    ];

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class)->withoutGlobalScope('tenant')->withTrashed();
    }

    public function amountDue(): float
    {
        return round(max(0, (float) $this->price - (float) ($this->club_amount ?? 0)), 2);
    }

    public function amountToCharge(): float
    {
        return round(max(0, $this->amountDue() - (float) ($this->deposit_paid ?? 0)), 2);
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class)->withoutGlobalScope('tenant')->withTrashed();
    }

    public function atHome(): bool
    {
        return $this->service_area_id !== null;
    }

    public function clubMembership(): BelongsTo
    {
        return $this->belongsTo(ClubMembership::class)->withoutGlobalScope('tenant');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class)->withTrashed();
    }

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AppointmentItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(AppointmentSeries::class, 'series_id');
    }

    public function review(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Review::class)->fromCustomers();
    }

    public function scopeOnDate($query, string $date)
    {
        return $query->whereDate('scheduled_date', $date);
    }

    public function scopeBlocking($query)
    {
        return $query->where('status', '!=', AppointmentStatus::Cancelado->value);
    }

    public function scopeConcluded($query)
    {
        return $query->where('status', \App\Enums\AppointmentStatus::Concluido->value);
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', \App\Enums\AppointmentStatus::Cancelado->value);
    }

    public function scopeBetweenDates($query, string $from, string $to)
    {
        return $query->whereDate('scheduled_date', '>=', $from)->whereDate('scheduled_date', '<=', $to);
    }

    public function scopeNotReminded($query)
    {
        return $query->whereNull('reminded_at');
    }

    public function scopeUpcoming($query)
    {
        $timezone = app(\App\Support\TenantContext::class)->current()?->timezone ?? config('app.timezone');

        return $query->whereDate('scheduled_date', '>=', now($timezone)->toDateString());
    }

    public function setCustomerPhoneAttribute($value): void
    {
        $this->attributes['customer_phone'] = \App\Support\Phone::format($value);
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OnlinePayment::class)->withoutGlobalScope('tenant');
    }
}
