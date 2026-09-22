<?php

namespace Database\Factories;

use App\Models\BusinessHour;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessHour>
 */
class BusinessHourFactory extends Factory
{
    protected $model = BusinessHour::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'weekday' => 1,
            'opens_at' => '09:00:00',
            'closes_at' => '18:00:00',
            'active' => true,
        ];
    }
}
