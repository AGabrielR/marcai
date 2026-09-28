<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const REMOVED_NAME = 'Cliente removido';

    public const REMOVED_PHONE = 'Removido';

    protected $fillable = [
        'tenant_id',
        'phone',
        'name',
        'email',
        'notes',
    ];

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = Phone::normalize($value);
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
