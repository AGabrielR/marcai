<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceArea extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'travel_minutes',
        'fee',
        'active',
        'sort_order',
    ];

    protected $casts = [
        'travel_minutes' => 'integer',
        'fee' => 'decimal:2',
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function travelSlots(int $interval): int
    {
        return (int) ceil(max(0, $this->travel_minutes) / max(5, $interval));
    }

    public function feeAmount(): float
    {
        return round((float) ($this->fee ?? 0), 2);
    }
}
