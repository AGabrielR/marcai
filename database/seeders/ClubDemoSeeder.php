<?php

namespace Database\Seeders;

use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\ClubService;
use App\Support\Phone;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;

class ClubDemoSeeder extends Seeder
{
    public function run(): void
    {
        $clubs = app(ClubService::class);
        $context = app(TenantContext::class);

        foreach ($this->blueprint() as $slug => $plans) {
            $tenant = Tenant::where('slug', $slug)->first();

            if (! $tenant || ClubPlan::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->exists()) {
                continue;
            }

            $context->set($tenant);

            foreach ($plans as $data) {
                $services = Service::query()->whereIn('name', $data['services'])->pluck('id')->all();

                if ($services === []) {
                    continue;
                }

                $plan = $clubs->create([
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'price' => $data['price'],
                    'uses_per_cycle' => $data['uses'],
                    'weekdays' => $data['weekdays'] ?? null,
                    'starts_at' => $data['starts_at'] ?? null,
                    'ends_at' => $data['ends_at'] ?? null,
                    'active' => true,
                    'service_ids' => $services,
                ]);

                foreach ($data['members'] as $phone) {
                    $customer = Customer::query()->where('phone', Phone::normalize($phone))->first();

                    if ($customer) {
                        $clubs->enroll($customer, $plan);
                    }
                }
            }

            $context->set(null);
        }
    }

    protected function blueprint(): array
    {
        return [
            'manicure' => [
                [
                    'name' => 'Clube da Unha',
                    'description' => '4 manicures por mês, com o horário de sempre garantido.',
                    'price' => 120,
                    'uses' => 4,
                    'weekdays' => [1, 2, 3, 4, 5],
                    'services' => ['Manicure Simples'],
                    'members' => ['(11) 98444-2211'],
                ],
            ],
            'barbearia' => [
                [
                    'name' => 'Barba em dia',
                    'description' => 'Barba completa quantas vezes quiser no mês, nos horários mais tranquilos.',
                    'price' => 89,
                    'uses' => null,
                    'weekdays' => [2, 3, 4],
                    'starts_at' => '09:00',
                    'ends_at' => '16:00',
                    'services' => ['Barba Completa'],
                    'members' => [],
                ],
            ],
        ];
    }
}
