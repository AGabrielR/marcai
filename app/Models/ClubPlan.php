<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClubPlan extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'price',
        'uses_per_cycle',
        'active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'uses_per_cycle' => 'integer',
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'club_plan_service');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ClubMembership::class);
    }

    public function isUnlimited(): bool
    {
        return $this->uses_per_cycle === null;
    }

    public function usesLabel(): string
    {
        if ($this->isUnlimited()) {
            return 'À vontade';
        }

        return $this->uses_per_cycle === 1 ? '1 vez por mês' : "{$this->uses_per_cycle} vezes por mês";
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
