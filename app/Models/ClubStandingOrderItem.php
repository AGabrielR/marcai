<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClubStandingOrderItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'club_standing_order_id',
        'service_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id')->withoutGlobalScope('tenant');
    }
}
