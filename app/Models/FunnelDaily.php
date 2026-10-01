<?php

namespace App\Models;

use App\Enums\FunnelEvent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FunnelDaily extends Model
{
    use HasFactory;

    protected $table = 'funnel_daily';

    protected $fillable = [
        'date',
        'source',
        'event',
        'count',
    ];

    protected $casts = [
        'date' => 'date',
        'event' => FunnelEvent::class,
        'count' => 'integer',
    ];
}
