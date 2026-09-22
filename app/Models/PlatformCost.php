<?php

namespace App\Models;

use App\Enums\CostRecurrence;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PlatformCost extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'category', 'amount', 'recurrence', 'active', 'notes'];

    protected $casts = [
        'amount' => 'decimal:2',
        'recurrence' => CostRecurrence::class,
        'active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function monthlyAmount(): float
    {
        return round((float) $this->amount * $this->recurrence->monthlyFactor(), 2);
    }
}
