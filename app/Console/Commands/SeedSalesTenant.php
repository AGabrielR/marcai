<?php

namespace App\Console\Commands;

use App\Enums\TenantMode;
use App\Enums\Weekday;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\TenantService;
use Illuminate\Console\Command;

class SeedSalesTenant extends Command
{
    protected $signature = 'marcai:comercial {--slug=apresentacao} {--password=}';

    protected $description = 'Cria ou atualiza a agenda onde o interessado marca uma apresentação';

    public function handle(TenantService $tenants): int
    {
        $slug = (string) $this->option('slug');
        $password = $this->option('password');

        $tenant = Tenant::where('slug', $slug)->first();

        $attributes = [
            'name' => 'Marcaí',
            'slug' => $slug,
            'segment' => 'Apresentação do sistema',
            'mode' => TenantMode::Servicos->value,
            'email' => config('app.legal.email'),
            'phone' => \App\Support\Phone::normalize((string) config('app.contact_phone')),
            'active' => true,
            'is_demo' => true,
            'primary_color' => '#0D9488',
            'secondary_color' => '#18181B',
            'slot_interval_minutes' => 30,
            'min_notice_minutes' => 120,
            'max_advance_days' => 21,
            'reminder_minutes_before' => 30,
            'reviews_enabled' => false,
            'payment_alerts_enabled' => false,
        ];

        if ($tenant) {
            $tenant->update($attributes);
            $this->line('Agenda comercial atualizada.');
        } else {
            $tenant = $tenants->create($attributes + [
                'owner_name' => config('app.contact_name'),
                'owner_email' => config('app.legal.email') ?: 'comercial@marcai.local',
                'owner_password' => $password ?: \Illuminate\Support\Str::password(14),
            ]);
            $this->line('Agenda comercial criada.');
        }

        $this->service($tenant);
        $this->hours($tenant);

        $this->newLine();
        $this->info('Pronto: '.$tenant->url);
        $this->line('Ajuste os horários em Configurações → Horários, no painel deste cliente.');

        if (! $tenant->wasRecentlyCreated && $password) {
            $this->warn('A senha só é definida na criação. Para trocar, use a tela do cliente.');
        }

        return self::SUCCESS;
    }

    protected function service(Tenant $tenant): void
    {
        Service::withoutGlobalScope('tenant')->updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'apresentacao'],
            [
                'name' => 'Apresentação do Marcaí',
                'description' => 'Uma conversa de 30 minutos, por vídeo ou telefone, para mostrar o sistema funcionando com a cara do seu negócio.',
                'price' => 0,
                'slots' => 1,
                'color' => '#0D9488',
                'active' => true,
            ]
        );
    }

    protected function hours(Tenant $tenant): void
    {
        if (BusinessHour::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->exists()) {
            return;
        }

        foreach ([Weekday::Segunda, Weekday::Terca, Weekday::Quarta, Weekday::Quinta, Weekday::Sexta] as $weekday) {
            foreach ([['09:00:00', '12:00:00'], ['14:00:00', '18:00:00']] as [$opens, $closes]) {
                BusinessHour::withoutGlobalScope('tenant')->create([
                    'tenant_id' => $tenant->id,
                    'weekday' => $weekday->value,
                    'opens_at' => $opens,
                    'closes_at' => $closes,
                ]);
            }
        }
    }
}
