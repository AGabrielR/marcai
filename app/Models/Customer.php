<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const REMOVED_NAME = 'Cliente removido';

    public const REMOVED_PHONE = 'Removido';

    protected $fillable = [
        'tenant_id',
        'guardian_id',
        'phone',
        'name',
        'aliases',
        'reviewed_at',
        'email',
        'notes',
    ];

    protected $casts = [
        'aliases' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = Phone::normalize($value);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(self::class, 'guardian_id');
    }

    public function dependents(): HasMany
    {
        return $this->hasMany(self::class, 'guardian_id');
    }

    public function isDependent(): bool
    {
        return $this->guardian_id !== null;
    }

    public function contactPhone(): ?string
    {
        if ($this->phone !== null || $this->guardian_id === null) {
            return $this->phone;
        }

        return $this->relationLoaded('guardian')
            ? $this->guardian?->phone
            : $this->guardian()->withoutGlobalScope('tenant')->withTrashed()->value('phone');
    }

    public function holderId(): int
    {
        return $this->guardian_id ?? $this->id;
    }

    public function clubMemberships(): HasMany
    {
        return $this->hasMany(ClubMembership::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function series(): HasMany
    {
        return $this->hasMany(AppointmentSeries::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(CustomerDevice::class);
    }

    public function firstName(): string
    {
        return strtok(trim((string) $this->name), ' ') ?: (string) $this->name;
    }
}
