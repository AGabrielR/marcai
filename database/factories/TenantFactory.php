<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'segment' => fake()->randomElement(['Barbearia', 'Manicure', 'Personal Trainer']),
            'email' => fake()->unique()->companyEmail(),
            'phone' => fake()->numerify('(##) ####-####'),
            'address' => fake()->address(),
            'active' => true,
            'primary_color' => '#0D9488',
            'secondary_color' => '#18181B',
            'timezone' => 'America/Sao_Paulo',
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 0,
            'max_advance_days' => 30,
            'reminder_minutes_before' => 20,
            'locations_enabled' => false,
            'whatsapp_template' => null,
            'orders_per_window' => 6,
        ];
    }

    public function withLocations(): static
    {
        return $this->state(fn (array $attributes) => ['locations_enabled' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['active' => false]);
    }
}
