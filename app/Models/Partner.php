<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Partner extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'email', 'phone', 'document', 'active', 'pix_key', 'pix_name'];

    protected $casts = ['active' => 'boolean'];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(PartnerPayout::class);
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }
    public function seller(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(User::class)->where('role', \App\Enums\UserRole::Vendedor->value)->oldest('id');
    }

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = \App\Support\Phone::format($value);
    }
}
