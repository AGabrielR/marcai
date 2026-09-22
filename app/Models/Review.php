<?php

namespace App\Models;

use App\Enums\ReviewAuthor;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'appointment_id',
        'author',
        'author_name',
        'score',
        'ease_score',
        'system_score',
        'features_score',
        'comment',
    ];

    protected $casts = [
        'author' => ReviewAuthor::class,
        'score' => 'integer',
        'ease_score' => 'integer',
        'system_score' => 'integer',
        'features_score' => 'integer',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function scopeFromCustomers($query)
    {
        return $query->where('author', ReviewAuthor::Cliente->value);
    }

    public function scopeFromTenants($query)
    {
        return $query->where('author', ReviewAuthor::Tenant->value);
    }

    public function classification(): string
    {
        return match (true) {
            $this->score >= 9 => 'promotor',
            $this->score >= 7 => 'neutro',
            default => 'detrator',
        };
    }
}
