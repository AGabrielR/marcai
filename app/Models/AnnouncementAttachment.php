<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AnnouncementAttachment extends Model
{
    use HasFactory, SoftDeletes;

    public const DISK = 'local';

    protected $fillable = [
        'announcement_id',
        'path',
        'original_name',
        'mime',
        'size',
        'position',
    ];

    protected $casts = [
        'size' => 'integer',
        'position' => 'integer',
    ];

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }
}
