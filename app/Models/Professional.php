<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Professional extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'role',
        'email',
        'phone',
        'color',
        'photo_path',
        'deposit_to_self',
        'pix_key',
        'pix_name',
        'active',
        'sort_order',
    ];

    protected $casts = [
        'active' => 'boolean',
        'deposit_to_self' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function scopeForService($query, ?int $serviceId)
    {
        if (! $serviceId) {
            return $query;
        }

        return $query->where(function ($inner) use ($serviceId) {
            $inner->whereHas('services', fn ($query) => $query->where('services.id', $serviceId))
                ->orWhereDoesntHave('services');
        });
    }

    public function scopeAtLocation($query, ?int $locationId)
    {
        if (! $locationId) {
            return $query;
        }

        return $query->where(function ($inner) use ($locationId) {
            $inner->whereHas('locations', fn ($query) => $query->where('locations.id', $locationId))
                ->orWhereDoesntHave('locations');
        });
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return \App\Services\ProfilePhotoService::url($this->photo_path);
    }

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = \App\Support\Phone::format($value);
    }
}
