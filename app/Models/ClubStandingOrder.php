<?php

namespace App\Models;

use App\Enums\FulfillmentType;
use App\Enums\Weekday;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClubStandingOrder extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'club_membership_id',
        'weekday',
        'start_time',
        'fulfillment',
        'delivery_address',
        'location_id',
        'active',
    ];

    protected $casts = [
        'weekday' => Weekday::class,
        'fulfillment' => FulfillmentType::class,
        'active' => 'boolean',
    ];

    public function membership(): BelongsTo
    {
        return $this->belongsTo(ClubMembership::class, 'club_membership_id')->withoutGlobalScope('tenant');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ClubStandingOrderItem::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withoutGlobalScope('tenant');
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }
}
