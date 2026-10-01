<?php

namespace App\Models;

use App\Enums\ClubMembershipStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClubMembership extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'club_plan_id',
        'status',
        'price',
        'started_on',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'status' => ClubMembershipStatus::class,
        'price' => 'decimal:2',
        'started_on' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScope('tenant')->withTrashed();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ClubPlan::class, 'club_plan_id')->withoutGlobalScope('tenant')->withTrashed();
    }

    public function charges(): HasMany
    {
        return $this->hasMany(ClubCharge::class);
    }

    public function standingOrders(): HasMany
    {
        return $this->hasMany(ClubStandingOrder::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scopeCovering($query)
    {
        return $query->where('status', ClubMembershipStatus::Ativa->value);
    }

    public function scopeOpen($query)
    {
        return $query->where('status', '!=', ClubMembershipStatus::Cancelada->value);
    }
}
