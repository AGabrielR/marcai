<?php

namespace App\Models;

use App\Enums\RecurrenceFrequency;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AppointmentSeries extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $table = 'appointment_series';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'service_id',
        'location_id',
        'professional_id',
        'customer_name',
        'customer_phone',
        'customer_email',
        'frequency',
        'occurrences',
        'starts_on',
        'ends_on',
        'start_time',
        'notes',
    ];

    protected $casts = [
        'frequency' => RecurrenceFrequency::class,
        'occurrences' => 'integer',
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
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

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'series_id');
    }

    public function setCustomerPhoneAttribute($value): void
    {
        $this->attributes['customer_phone'] = \App\Support\Phone::format($value);
    }
}
