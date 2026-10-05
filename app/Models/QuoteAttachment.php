<?php

namespace App\Models;

use App\Enums\QuoteAttachmentKind;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuoteAttachment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'quote_request_id',
        'kind',
        'path',
        'original_name',
        'mime',
        'size',
        'position',
    ];

    protected $casts = [
        'kind' => QuoteAttachmentKind::class,
        'size' => 'integer',
        'position' => 'integer',
    ];

    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }
}
