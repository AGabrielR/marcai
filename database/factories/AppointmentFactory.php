<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'service_id' => Service::factory(),
            'code' => strtoupper(Str::random(8)),
            'customer_name' => fake()->name(),
            'customer_phone' => fake()->numerify('(##) 9####-####'),
            'customer_email' => fake()->safeEmail(),
            'scheduled_date' => now()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'slots' => 1,
            'price' => 50,
            'status' => AppointmentStatus::Pendente,
            'notes' => null,
        ];
    }
}
