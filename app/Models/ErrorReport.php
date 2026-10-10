<?php

namespace App\Models;

use App\Enums\ErrorSource;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ErrorReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'fingerprint',
        'source',
        'exception_class',
        'file',
        'line',
        'message',
        'trace',
        'method',
        'url',
        'tenant_slug',
        'user_id',
        'user_role',
        'device',
        'user_agent',
        'viewport',
        'translated',
        'occurrences',
        'first_seen_at',
        'last_seen_at',
        'resolved_at',
        'reopened_at',
        'notified_at',
    ];

    protected $casts = [
        'source' => ErrorSource::class,
        'user_role' => UserRole::class,
        'line' => 'integer',
        'translated' => 'boolean',
        'occurrences' => 'integer',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'resolved_at' => 'datetime',
        'reopened_at' => 'datetime',
        'notified_at' => 'datetime',
    ];

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }
}
