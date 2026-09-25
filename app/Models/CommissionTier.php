<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommissionTier extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'min_clients', 'percent', 'active'];

    protected $casts = [
        'min_clients' => 'integer',
        'percent' => 'decimal:2',
        'active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('min_clients');
    }
}
