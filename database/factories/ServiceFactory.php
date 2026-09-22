<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'tenant_id' => Tenant::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'price' => fake()->randomFloat(2, 30, 200),
            'slots' => 1,
            'color' => '#0D9488',
            'active' => true,
            'sort_order' => 0,
        ];
    }

    public function slots(int $slots): static
    {
        return $this->state(fn (array $attributes) => ['slots' => $slots]);
    }
}
