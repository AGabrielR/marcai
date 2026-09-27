<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::Cliente,
            'active' => true,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
            'tenant_id' => null,
        ]);
    }

    public function staffOf(Tenant $tenant, ?Professional $professional = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Funcionario,
            'tenant_id' => $tenant->id,
            'professional_id' => $professional?->id,
        ]);
    }

    public function ofTenant(Tenant $tenant): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Cliente,
            'tenant_id' => $tenant->id,
        ]);
    }
}
