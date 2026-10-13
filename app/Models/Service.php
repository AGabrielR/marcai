<?php

namespace App\Models;

use App\Enums\QuoteForm;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Service extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'description',
        'price',
        'slots',
        'capacity',
        'quote_form',
        'place',
        'color',
        'image_path',
        'active',
        'sort_order',
    ];

    protected $appends = ['image_url'];

    protected $casts = [
        'price' => 'decimal:2',
        'slots' => 'integer',
        'capacity' => 'integer',
        'quote_form' => QuoteForm::class,
        'place' => \App\Enums\ServicePlace::class,
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function placeOrDefault(): \App\Enums\ServicePlace
    {
        return $this->place ?? \App\Enums\ServicePlace::NoLocal;
    }

    public function classCapacity(): int
    {
        if ($this->requiresQuote() || $this->placeOrDefault() !== \App\Enums\ServicePlace::NoLocal) {
            return 1;
        }

        return max(1, (int) $this->capacity);
    }

    public function isClass(): bool
    {
        return $this->classCapacity() > 1;
    }

    public function requiresQuote(): bool
    {
        return $this->quote_form !== null;
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function professionals(): BelongsToMany
    {
        return $this->belongsToMany(Professional::class);
    }

    public function scopeForProfessional($query, ?int $professionalId)
    {
        if (! $professionalId) {
            return $query;
        }

        $restricted = DB::table('professional_service')
            ->where('professional_id', $professionalId)
            ->exists();

        if (! $restricted) {
            return $query;
        }

        return $query->whereHas(
            'professionals',
            fn ($inner) => $inner->where('professionals.id', $professionalId)
        );
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function durationMinutes(int $slotInterval): int
    {
        return $this->slots * $slotInterval;
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return str_starts_with($this->image_path, 'http')
            ? $this->image_path
            : '/storage/'.$this->image_path;
    }
}
