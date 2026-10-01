<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspectView extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['prospect_id', 'device'];

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }
}
