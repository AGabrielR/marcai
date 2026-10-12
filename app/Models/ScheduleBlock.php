<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ScheduleBlock extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'location_id',
        'professional_id',
        'pauses_access',
        'reason',
        'starts_on',
        'ends_on',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'pauses_access' => 'boolean',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    public function isAllDay(): bool
    {
        return $this->starts_at === null && $this->ends_at === null;
    }

    public function windowStart(): string
    {
        return substr($this->starts_at ?? '00:00:00', 0, 5);
    }

    public function windowEnd(): string
    {
        return substr($this->ends_at ?? '23:59:59', 0, 5);
    }

    public function scopeCoveringDate(Builder $query, string $date): Builder
    {
        return $query->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date);
    }

    public function scopeUpcoming(Builder $query, string $today): Builder
    {
        return $query->whereDate('ends_on', '>=', $today);
    }

    public function appliesTo(?int $locationId, ?int $professionalId): bool
    {
        if ($this->location_id !== null && $this->location_id !== $locationId) {
            return false;
        }

        if ($this->professional_id !== null && $this->professional_id !== $professionalId) {
            return false;
        }

        return true;
    }
}
