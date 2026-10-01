<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'phone',
        'password',
        'role',
        'partner_id',
        'professional_id',
        'active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'active' => 'boolean',
            'last_seen_at' => 'datetime',
            'prospect_messages' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = \App\Support\Phone::normalize($value);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isSeller(): bool
    {
        return $this->role === UserRole::Vendedor;
    }

    public function sellsForPartner(): bool
    {
        return $this->isSeller() && $this->partner_id !== null;
    }

    public function partner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Partner::class);
    }

    public function isCliente(): bool
    {
        return $this->role === UserRole::Cliente;
    }

    public function isStaff(): bool
    {
        return $this->role === UserRole::Funcionario;
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class)->withoutGlobalScope('tenant')->withTrashed();
    }

    public function agendaProfessionalId(): ?int
    {
        return $this->isStaff() ? $this->professional_id : null;
    }

    public function canAccessAppointment(?int $professionalId): bool
    {
        $scope = $this->agendaProfessionalId();

        return $scope === null || $scope === $professionalId;
    }
}
