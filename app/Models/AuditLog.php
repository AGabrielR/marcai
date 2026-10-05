<?php

namespace App\Models;

use App\Enums\AuditActor;
use App\Enums\AuditEvent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'auditable_type',
        'auditable_id',
        'auditable_label',
        'event',
        'actor_type',
        'actor_id',
        'actor_name',
        'source',
        'changes',
        'ip',
        'created_at',
    ];

    protected $casts = [
        'event' => AuditEvent::class,
        'actor_type' => AuditActor::class,
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
