<?php

namespace App\Models;

use App\Enums\Weekday;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BusinessHour extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'weekday',
        'opens_at',
        'closes_at',
        'active',
    ];

    protected $casts = [
        'weekday' => Weekday::class,
        'active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeForWeekday($query, int $weekday)
    {
        return $query->where('weekday', $weekday);
    }
}
