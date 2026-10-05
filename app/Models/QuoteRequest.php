<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuoteRequest extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'service_id',
        'professional_id',
        'customer_id',
        'code',
        'status',
        'customer_name',
        'customer_phone',
        'description',
        'details',
        'preferred_days',
        'price',
        'duration_minutes',
        'sessions',
        'reply',
        'responded_at',
        'responded_by_id',
        'valid_until',
    ];

    protected $casts = [
        'status' => QuoteStatus::class,
        'details' => 'array',
        'preferred_days' => 'array',
        'price' => 'decimal:2',
        'duration_minutes' => 'integer',
        'sessions' => 'integer',
        'responded_at' => 'datetime',
        'valid_until' => 'date',
    ];

    public function setCustomerPhoneAttribute($value): void
    {
        $this->attributes['customer_phone'] = Phone::format($value);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_id')->withTrashed();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(QuoteAttachment::class)->orderBy('position');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
