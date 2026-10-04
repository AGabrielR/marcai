<?php

namespace App\Models;

use App\Enums\ProspectStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prospect extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'demo_tenant_id',
        'name',
        'contact_name',
        'phone',
        'instagram',
        'city',
        'niche',
        'color',
        'status',
        'source',
        'follow_ups',
        'contacted_at',
        'last_contact_at',
        'next_follow_up_on',
        'notes',
        'uses_other_system',
        'current_system',
        'whatsapp_invalid',
        'tested_at',
        'demo_views',
        'demo_first_viewed_at',
        'demo_last_viewed_at',
    ];

    protected $attributes = [
        'source' => 1,
    ];

    protected $casts = [
        'status' => ProspectStatus::class,
        'source' => \App\Enums\ProspectSource::class,
        'follow_ups' => 'integer',
        'contacted_at' => 'datetime',
        'last_contact_at' => 'datetime',
        'next_follow_up_on' => 'date',
        'uses_other_system' => 'boolean',
        'whatsapp_invalid' => 'boolean',
        'tested_at' => 'datetime',
        'demo_views' => 'integer',
        'demo_first_viewed_at' => 'datetime',
        'demo_last_viewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function views(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProspectView::class);
    }

    public function demo(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'demo_tenant_id');
    }

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = \App\Support\Phone::normalize((string) $value);
    }

    public function setInstagramAttribute($value): void
    {
        $this->attributes['instagram'] = self::normalizeInstagram($value);
    }

    public static function normalizeInstagram($value): ?string
    {
        $handle = strtolower(trim((string) $value));
        $handle = preg_replace('~^(https?://)?(www\.)?instagram\.com/~', '', $handle);
        $handle = trim(explode('?', $handle)[0], "/@ \t");

        return $handle !== '' ? $handle : null;
    }
}
