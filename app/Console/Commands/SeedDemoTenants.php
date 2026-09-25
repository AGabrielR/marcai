<?php

namespace App\Console\Commands;

use App\Enums\TenantMode;
use App\Enums\UserRole;
use App\Enums\Weekday;
use App\Models\BusinessHour;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class SeedDemoTenants extends Command
{
    protected $signature = 'marcai:demo {--password=}';

    protected $description = 'Cria ou atualiza os dois clientes de demonstracao';

    public function handle(TenantService $tenants): int
    {
        $password = $this->option('password') ?: 'demonstracao2026';

        $salon = $this->salon($tenants, $password);
        $bakery = $this->bakery($tenants, $password);

        $this->newLine();
        $this->info('Clientes de demonstracao prontos:');

        foreach ([$salon, $bakery] as $tenant) {
            $this->line('  '.$tenant->url.'  ('.$tenant->slug.'@demo.marcai)');
        }

        $this->line('  senha: '.$password);

        return self::SUCCESS;
    }

    protected function base(TenantService $tenants, array $attributes, string $ownerName, string $password): Tenant
    {
        $existing = Tenant::where('slug', $attributes['slug'])->first();

        if ($existing) {
            $tenants->update($existing, $attributes);

            return $existing->refresh();
        }

        return $tenants->create($attributes + [
            'owner_name' => $ownerName,
            'owner_email' => $attributes['slug'].'@demo.marcai',
            'owner_password' => Hash::make($password),
        ]);
    }

    protected function owner(Tenant $tenant, string $name, string $password): void
    {
        User::updateOrCreate(
            ['email' => $tenant->slug.'@demo.marcai'],
            [
                'tenant_id' => $tenant->id,
                'name' => $name,
                'password' => Hash::make($password),
                'role' => UserRole::Cliente,
                'active' => true,
            ]
        );
    }

    protected function hours(Tenant $tenant, string $opens, string $closes, array $weekdays): void
    {
        BusinessHour::where('tenant_id', $tenant->id)->forceDelete();

        foreach ($weekdays as $weekday) {
            BusinessHour::create([
                'tenant_id' => $tenant->id,
                'weekday' => $weekday,
                'opens_at' => $opens,
                'closes_at' => $closes,
            ]);
        }
    }

    protected function service(Tenant $tenant, array $data): Service
    {
        return Service::updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => $data['slug']],
            array_merge($data, ['tenant_id' => $tenant->id, 'active' => true])
        );
    }

    protected function salon(TenantService $tenants, string $password): Tenant
    {
        $tenant = $this->base($tenants, [
            'name' => 'Salão Aurora',
            'slug' => 'salao-aurora',
            'segment' => 'Salão de beleza',
            'mode' => TenantMode::Servicos->value,
            'is_demo' => true,
            'active' => true,
            'professionals_enabled' => true,
            'primary_color' => '#B45309',
            'secondary_color' => '#1C1917',
            'phone' => '(11) 98888-1010',
            'address' => 'Rua das Acácias, 120 — São Paulo/SP',
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 60,
            'max_advance_days' => 45,
        ], 'Aurora Martins', $password);

        $this->owner($tenant, 'Aurora Martins', $password);
        $this->hours($tenant, '09:00', '19:00', [
            Weekday::Terca->value, Weekday::Quarta->value, Weekday::Quinta->value,
            Weekday::Sexta->value, Weekday::Sabado->value,
        ]);

        $corte = $this->service($tenant, ['slug' => 'corte-feminino', 'name' => 'Corte feminino', 'description' => 'Lavagem, corte e finalização.', 'price' => 90, 'slots' => 2, 'color' => '#B45309', 'sort_order' => 1]);
        $escova = $this->service($tenant, ['slug' => 'escova', 'name' => 'Escova', 'description' => 'Modelagem com secador e escova.', 'price' => 60, 'slots' => 1, 'color' => '#D97706', 'sort_order' => 2]);
        $coloracao = $this->service($tenant, ['slug' => 'coloracao', 'name' => 'Coloração', 'description' => 'Tintura completa com hidratação.', 'price' => 180, 'slots' => 4, 'color' => '#92400E', 'sort_order' => 3]);
        $manicure = $this->service($tenant, ['slug' => 'manicure', 'name' => 'Manicure', 'description' => 'Cutícula, lixa e esmaltação.', 'price' => 45, 'slots' => 1, 'color' => '#EC4899', 'sort_order' => 4]);
        $pedicure = $this->service($tenant, ['slug' => 'pedicure', 'name' => 'Pedicure', 'description' => 'Cuidado completo dos pés.', 'price' => 55, 'slots' => 2, 'color' => '#DB2777', 'sort_order' => 5]);

        $rafael = Professional::updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'rafael'],
            ['name' => 'Rafael Nunes', 'role' => 'Cabeleireiro', 'color' => '#B45309', 'active' => true, 'sort_order' => 1]
        );
        $carla = Professional::updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'carla'],
            ['name' => 'Carla Ribeiro', 'role' => 'Manicure', 'color' => '#EC4899', 'active' => true, 'sort_order' => 2]
        );

        $rafael->services()->sync([$corte->id, $escova->id, $coloracao->id]);
        $carla->services()->sync([$manicure->id, $pedicure->id]);

        return $tenant;
    }

    protected function bakery(TenantService $tenants, string $password): Tenant
    {
        $tenant = $this->base($tenants, [
            'name' => 'Forno & Afeto',
            'slug' => 'forno-e-afeto',
            'segment' => 'Bolos e pães sob encomenda',
            'mode' => TenantMode::Produtos->value,
            'is_demo' => true,
            'active' => true,
            'delivery_enabled' => true,
            'delivery_fee' => 12,
            'orders_per_window' => 5,
            'primary_color' => '#C2410C',
            'secondary_color' => '#1C1917',
            'phone' => '(11) 97777-2020',
            'address' => 'Rua do Trigo, 45 — São Paulo/SP',
            'slot_interval_minutes' => 60,
            'min_notice_minutes' => 1440,
            'max_advance_days' => 30,
        ], 'Beatriz Amaral', $password);

        $this->owner($tenant, 'Beatriz Amaral', $password);
        $this->hours($tenant, '08:00', '18:00', [
            Weekday::Terca->value, Weekday::Quarta->value, Weekday::Quinta->value,
            Weekday::Sexta->value, Weekday::Sabado->value,
        ]);

        foreach ([
            ['slug' => 'bolo-cenoura', 'name' => 'Bolo de cenoura com brigadeiro', 'description' => 'Massa fofinha e cobertura generosa. Serve 12 fatias.', 'price' => 85, 'color' => '#C2410C', 'sort_order' => 1],
            ['slug' => 'bolo-limao', 'name' => 'Bolo de limão siciliano', 'description' => 'Recheio de curd e glacê cítrico. Serve 10 fatias.', 'price' => 95, 'color' => '#CA8A04', 'sort_order' => 2],
            ['slug' => 'pao-caseiro', 'name' => 'Pão caseiro (2 unidades)', 'description' => 'Fermentação natural de 18 horas.', 'price' => 32, 'color' => '#92400E', 'sort_order' => 3],
            ['slug' => 'focaccia', 'name' => 'Focaccia de alecrim', 'description' => 'Azeite, alecrim fresco e flor de sal.', 'price' => 45, 'color' => '#A16207', 'sort_order' => 4],
            ['slug' => 'cesta-cafe', 'name' => 'Cesta de café da manhã', 'description' => 'Pães, bolo, geleia e suco. Serve 2 pessoas.', 'price' => 140, 'color' => '#B45309', 'sort_order' => 5],
        ] as $product) {
            $this->service($tenant, array_merge($product, ['slots' => 1]));
        }

        return $tenant;
    }
}
