<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\RecurrenceFrequency;
use App\Enums\TenantMode;
use App\Enums\ReviewAuthor;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Review;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\LocationService;
use App\Services\ProfessionalService;
use App\Services\RecurrenceService;
use App\Models\Plan;
use App\Models\Partner;
use App\Models\PlatformCost;
use App\Models\Subscription;
use App\Enums\SubscriptionStatus;
use App\Enums\CostRecurrence;
use App\Services\ServiceService;
use App\Services\TenantService;
use App\Enums\AnnouncementAudience;
use App\Services\AnnouncementService;
use App\Support\CustomerBackfill;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        \App\Services\AuditService::disable();

        try {
            $this->seedEverything();
        } finally {
            \App\Services\AuditService::enable();
        }
    }

    protected function seedEverything(): void
    {
        if (User::where('email', 'admin@agenda.local')->exists()) {
            return;
        }

        User::create([
            'name' => 'Antonio',
            'email' => 'admin@agenda.local',
            'password' => 'password',
            'role' => UserRole::Admin,
            'active' => true,
        ]);

        $tenants = app(TenantService::class);
        $services = app(ServiceService::class);
        $locations = app(LocationService::class);
        $team = app(ProfessionalService::class);

        foreach ($this->blueprint() as $data) {
            $tenant = $tenants->create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'segment' => $data['segment'],
                'email' => $data['owner_email'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'active' => true,
                'primary_color' => $data['primary_color'],
                'secondary_color' => $data['secondary_color'],
                'slot_interval_minutes' => $data['interval'],
                'min_notice_minutes' => 60,
                'max_advance_days' => 30,
                'owner_name' => $data['owner_name'],
                'owner_email' => $data['owner_email'],
                'owner_password' => 'password',
                'reminder_minutes_before' => 20,
                'mode' => $data['mode'] ?? TenantMode::Servicos->value,
                'delivery_enabled' => $data['delivery_enabled'] ?? false,
                'delivery_fee' => $data['delivery_fee'] ?? null,
                'orders_per_window' => $data['orders_per_window'] ?? 6,
                'locations_enabled' => $data['locations_enabled'],
                'professionals_enabled' => $data['professionals_enabled'] ?? false,
                'reviews_enabled' => true,
            ]);

            $services->createDefaults($tenant, $data['services']);
            $locations->createDefaults($tenant, $data['locations']);

            if (! empty($data['professionals'])) {
                $units = Location::where('tenant_id', $tenant->id)->pluck('id', 'name');

                $team->createDefaults($tenant, collect($data['professionals'])
                    ->map(fn (array $professional) => $professional + [
                        'location_ids' => collect($professional['units'] ?? [])
                            ->map(fn (string $name) => $units[$name] ?? null)
                            ->filter()
                            ->values()
                            ->all(),
                    ])
                    ->all());
            }

            $this->seedBlocks($tenant);
            $this->seedAppointments($tenant);
            $this->seedHistory($tenant);
            $this->seedRecurrence($tenant, $data);
            $this->seedReviews($tenant);
            $this->seedStaff($tenant, $data['staff'] ?? []);
        }

        $this->seedBilling();

        $this->seedAnnouncements();

        $linked = (new CustomerBackfill)->run();

        $this->command?->info(sprintf(
            'Clientes: %d criados, %d agendamentos e %d recorrências ligados, %d sem telefone válido.',
            $linked['customers_created'],
            $linked['appointments_linked'],
            $linked['series_linked'],
            $linked['skipped'],
        ));

        $this->call(ClubDemoSeeder::class);

        app(AvailabilityService::class);
    }

    protected function seedAnnouncements(): void
    {
        $announcements = app(AnnouncementService::class);
        $admin = User::where('email', 'admin@agenda.local')->firstOrFail();

        $announcements->publish($admin, null, [
            'title' => 'Chegou a tela de Clientes',
            'body' => "Agora cada pessoa que agenda vira um cliente, com histórico e total gasto.\n\nNo filtro \"sem vir há 60 dias\" você vê quem sumiu e chama pelo WhatsApp com um toque.",
            'audience' => AnnouncementAudience::DonosEEquipe->value,
            'link_url' => '/painel/clientes',
            'link_label' => 'Ver clientes',
            'highlight' => false,
        ]);

        $barbershop = Tenant::where('slug', 'barbearia')->first();
        $rodrigo = User::where('email', 'rodrigo@agenda.local')->first();

        if ($barbershop && $rodrigo) {
            $announcements->publish(User::where('email', 'barbearia@agenda.local')->firstOrFail(), $barbershop, [
                'title' => 'Sábado abrimos às 8h',
                'body' => "Rodrigo, neste sábado a barbearia abre mais cedo.\nChegue às 7h45 para arrumar a bancada.",
                'audience' => AnnouncementAudience::Escolhidos->value,
                'user_ids' => [$rodrigo->id],
                'highlight' => false,
            ]);
        }
    }

    protected function seedStaff(Tenant $tenant, array $staff): void
    {
        foreach ($staff as $member) {
            User::create([
                'tenant_id' => $tenant->id,
                'name' => $member['name'],
                'email' => $member['email'],
                'password' => 'password',
                'role' => UserRole::Funcionario,
                'professional_id' => \App\Models\Professional::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenant->id)
                    ->where('name', $member['professional'])
                    ->value('id'),
                'active' => true,
            ]);
        }
    }

    protected function seedAppointments(Tenant $tenant): void
    {
        $catalog = Service::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->get();
        $places = \App\Models\Location::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->get();
        $crew = \App\Models\Professional::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->get();
        $customers = [
            ['Marina Alves', '(11) 98811-2233'],
            ['Rafael Duarte', '(11) 99722-8181'],
            ['Juliana Prado', '(21) 98123-4455'],
            ['Carlos Mendes', '(31) 99444-7788'],
            ['Beatriz Nunes', '(41) 98555-1212'],
            ['Diego Farias', '(51) 99666-3434'],
        ];

        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $slotInterval = $tenant->slot_interval_minutes;
        $statuses = [AppointmentStatus::Pendente, AppointmentStatus::Confirmado, AppointmentStatus::Confirmado];

        foreach ([0, 1, 2, 4] as $index => $offset) {
            $day = $today->addDays($offset);

            if (in_array($day->dayOfWeek, [0], true)) {
                continue;
            }

            $service = $catalog[$index % $catalog->count()];
            [$name, $phone] = $customers[$index % count($customers)];
            $hour = 9 + ($index * 2);
            $start = $day->setTime($hour, 0);

            Appointment::create([
                'tenant_id' => $tenant->id,
                'service_id' => $service->id,
                'location_id' => $places->isNotEmpty() ? $places[$index % $places->count()]->id : null,
                'professional_id' => $crew->isNotEmpty() ? $crew[$index % $crew->count()]->id : null,
                'code' => strtoupper(Str::random(8)),
                'customer_name' => $name,
                'customer_phone' => $phone,
                'customer_email' => Str::slug($name, '.').'@exemplo.com',
                'scheduled_date' => $day->toDateString(),
                'start_time' => $start->format('H:i:00'),
                'end_time' => $start->addMinutes($service->slots * $slotInterval)->format('H:i:00'),
                'slots' => $service->slots,
                'price' => $service->price,
                'status' => $statuses[$index % count($statuses)],
                'notes' => null,
            ]);
        }
    }

    protected function seedBilling(): void
    {
        $plans = collect([
            ['name' => 'Essencial', 'referral_max_percent' => 20, 'price' => 59, 'commission' => 20, 'max_professionals' => 1, 'max_locations' => 1,
             'description' => 'Uma unidade, um profissional, agendamentos ilimitados.'],
            ['name' => 'Profissional', 'referral_max_percent' => 30, 'price' => 149, 'commission' => 30, 'max_professionals' => 5, 'max_locations' => 2,
             'description' => 'Até 5 profissionais, 2 unidades, relatórios e avaliações.'],
            ['name' => 'Negócio', 'referral_max_percent' => 50, 'price' => 249, 'commission' => 50, 'max_professionals' => null, 'max_locations' => null,
             'description' => 'Profissionais e unidades ilimitados, suporte prioritário.'],
        ])->map(fn (array $plan, int $index) => Plan::create($plan + [
            'slug' => Str::slug($plan['name']),
            'active' => true,
            'sort_order' => $index,
        ]));

        $partner = Partner::create([
            'name' => 'Camila Ferraz',
            'email' => 'camila@parceiros.local',
            'phone' => '(67) 98888-1234',
            'active' => true,
        ]);

        User::create([
            'name' => 'Camila Ferraz',
            'email' => 'vendedor@agenda.local',
            'password' => 'password',
            'role' => UserRole::Vendedor,
            'partner_id' => $partner->id,
            'active' => true,
        ]);

        foreach ([
            ['VM no Google Cloud (e2-small)', 'Infraestrutura', 135.00, CostRecurrence::Mensal],
            ['Domínio marcaionline.com.br', 'Domínio', 40.00, CostRecurrence::Anual],
            ['Backup e armazenamento', 'Infraestrutura', 18.00, CostRecurrence::Mensal],
        ] as [$name, $category, $amount, $recurrence]) {
            PlatformCost::create([
                'name' => $name,
                'category' => $category,
                'amount' => $amount,
                'recurrence' => $recurrence,
                'active' => true,
            ]);
        }

        $assignments = [
            'barbearia' => [1, SubscriptionStatus::Ativa, $partner->id],
            'manicure' => [0, SubscriptionStatus::Ativa, null],
            'cookies' => [1, SubscriptionStatus::Teste, $partner->id],
            'personal' => [0, SubscriptionStatus::Ativa, null],
        ];

        foreach ($assignments as $slug => [$planIndex, $status, $partnerId]) {
            $tenant = Tenant::where('slug', $slug)->first();

            if (! $tenant) {
                continue;
            }

            $plan = $plans[$planIndex];

            Subscription::create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'partner_id' => $partnerId,
                'price' => $plan->price,
                'commission' => $partnerId ? $plan->commission : 0,
                'status' => $status,
                'started_on' => now()->subMonths(2)->toDateString(),
                'trial_ends_on' => $status === SubscriptionStatus::Teste ? now()->addDays(10)->toDateString() : null,
            ]);
        }
    }

    protected function seedHistory(Tenant $tenant): void
    {
        $catalog = Service::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->get();
        $places = \App\Models\Location::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->get();
        $crew = \App\Models\Professional::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->get();

        $customers = ['Helena Braga', 'Otávio Pinto', 'Sabrina Rocha', 'Vitor Campos', 'Lúcia Fontes', 'Igor Bastos'];
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $slotInterval = $tenant->slot_interval_minutes;

        foreach (range(1, 18) as $index) {
            $day = $today->subDays($index);

            if ($day->dayOfWeek === 0) {
                continue;
            }

            $service = $catalog[$index % $catalog->count()];
            $start = $day->setTime(9 + ($index % 7), 0);
            $cancelled = $index % 7 === 0;

            Appointment::create([
                'tenant_id' => $tenant->id,
                'service_id' => $service->id,
                'location_id' => $places->isNotEmpty() ? $places[$index % $places->count()]->id : null,
                'professional_id' => $crew->isNotEmpty() ? $crew[$index % $crew->count()]->id : null,
                'code' => strtoupper(Str::random(8)),
                'customer_name' => $customers[$index % count($customers)],
                'customer_phone' => sprintf('(11) 9%04d-%04d', 1000 + $index * 37, 2000 + $index * 53),
                'customer_email' => null,
                'scheduled_date' => $day->toDateString(),
                'start_time' => $start->format('H:i:00'),
                'end_time' => $start->addMinutes($service->slots * $slotInterval)->format('H:i:00'),
                'slots' => $service->slots,
                'price' => $service->price,
                'status' => $cancelled ? AppointmentStatus::Cancelado : AppointmentStatus::Concluido,
                'paid_at' => $cancelled || $index % 5 === 0 ? null : now()->subDays($index),
                'payment_method' => $cancelled || $index % 5 === 0 ? null : PaymentMethod::cases()[$index % 5],
                'notes' => null,
                'reminded_at' => now(),
            ]);
        }
    }

    protected function seedRecurrence(Tenant $tenant, array $data): void
    {
        if (empty($data['recurrence'])) {
            return;
        }

        $service = Service::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('name', $data['recurrence']['service'])
            ->first();

        if (! $service) {
            return;
        }

        $start = CarbonImmutable::now($tenant->timezone)->startOfDay()->next($data['recurrence']['weekday']);

        try {
            app(RecurrenceService::class)->create($tenant, [
                'service_id' => $service->id,
                'scheduled_date' => $start->toDateString(),
                'start_time' => $data['recurrence']['time'],
                'customer_name' => $data['recurrence']['customer'],
                'customer_phone' => $data['recurrence']['phone'],
                'frequency' => RecurrenceFrequency::Semanal->value,
                'occurrences' => 6,
                'notes' => 'Pacote fechado.',
            ]);
        } catch (ValidationException $exception) {
            $this->command?->warn("Recorrencia de demonstracao ignorada para {$tenant->slug}: horario indisponivel.");
        }
    }

    protected function seedReviews(Tenant $tenant): void
    {
        $scores = [10, 9, 10, 8, 9, 7, 10, 5, 9, 10];
        $comments = [
            'Consegui marcar em 30 segundos pelo celular.',
            'Bem simples, só senti falta de poder remarcar sozinho.',
            'Muito prático, gostei de escolher o profissional.',
            null,
            'Achei bom, mas demorou pra carregar uma vez.',
        ];

        $appointments = Appointment::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->orderBy('id')
            ->limit(count($scores))
            ->get();

        foreach ($appointments as $index => $appointment) {
            Review::create([
                'tenant_id' => $tenant->id,
                'appointment_id' => $appointment->id,
                'author' => ReviewAuthor::Cliente,
                'author_name' => $appointment->customer_name,
                'score' => $scores[$index],
                'ease_score' => min(10, $scores[$index] + 1),
                'system_score' => max(0, $scores[$index] - 1),
                'features_score' => $scores[$index],
                'comment' => $comments[$index % count($comments)],
            ]);
        }

        $owner = User::where('tenant_id', $tenant->id)->first();

        if ($owner) {
            Review::create([
                'tenant_id' => $tenant->id,
                'appointment_id' => null,
                'author' => ReviewAuthor::Tenant,
                'author_name' => $owner->name,
                'score' => 9,
                'ease_score' => 9,
                'system_score' => 8,
                'features_score' => 9,
                'comment' => 'Resolve bem o dia a dia. Faltam relatórios de comissão.',
            ]);
        }
    }

    protected function seedBlocks(Tenant $tenant): void
    {
        $today = CarbonImmutable::now($tenant->timezone);

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'reason' => 'Feriado',
            'starts_on' => $today->addDays(12)->toDateString(),
            'ends_on' => $today->addDays(12)->toDateString(),
        ]);

        ScheduleBlock::create([
            'tenant_id' => $tenant->id,
            'reason' => 'Fecha mais cedo',
            'starts_on' => $today->addDays(4)->toDateString(),
            'ends_on' => $today->addDays(4)->toDateString(),
            'starts_at' => '16:00:00',
            'ends_at' => '23:59:00',
        ]);
    }

    protected function blueprint(): array
    {
        return [
            [
                'name' => 'Barbearia Navalha de Ouro',
                'slug' => 'barbearia',
                'locations_enabled' => true,
                'professionals_enabled' => true,
                'professionals' => [
                    ['name' => 'Marcos Barbeiro', 'role' => 'Barbeiro', 'color' => '#0D9488', 'units' => ['Unidade Centro']],
                    ['name' => 'Rodrigo Lima', 'role' => 'Barbeiro', 'color' => '#0EA5E9', 'units' => ['Unidade Pinheiros']],
                    ['name' => 'Wesley Souza', 'role' => 'Barbeiro sênior', 'color' => '#8B5CF6', 'units' => ['Unidade Centro', 'Unidade Pinheiros']],
                ],
                'staff' => [
                    ['name' => 'Rodrigo Lima', 'email' => 'rodrigo@agenda.local', 'professional' => 'Rodrigo Lima'],
                ],
                'segment' => 'Barbearia',
                'phone' => '(11) 3333-1010',
                'address' => 'Rua das Tesouras, 120 - São Paulo/SP',
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'interval' => 30,
                'owner_name' => 'Marcos Barbeiro',
                'owner_email' => 'barbearia@agenda.local',
                'recurrence' => [
                    'service' => 'Corte Masculino',
                    'customer' => 'Eduardo Nunes',
                    'phone' => '(11) 98222-3344',
                    'weekday' => CarbonImmutable::WEDNESDAY,
                    'time' => '16:00',
                ],
                'services' => [
                    ['name' => 'Corte Masculino', 'description' => 'Corte na tesoura ou máquina, com finalização.', 'price' => 45, 'slots' => 1, 'color' => '#F97316'],
                    ['name' => 'Barba Completa', 'description' => 'Toalha quente, navalha e hidratação.', 'price' => 35, 'slots' => 1, 'color' => '#0EA5E9'],
                    ['name' => 'Cabelo e Barba', 'description' => 'Combo completo, ocupa dois horários seguidos.', 'price' => 70, 'slots' => 2, 'color' => '#10B981'],
                    ['name' => 'Platinado', 'description' => 'Descoloração e matização, ocupa três horários.', 'price' => 180, 'slots' => 3, 'color' => '#8B5CF6'],
                ],
                'locations' => [
                    ['name' => 'Unidade Centro', 'address' => 'Rua das Tesouras, 120 - São Paulo/SP', 'reference' => 'Ao lado da praça'],
                    ['name' => 'Unidade Pinheiros', 'address' => 'Rua dos Pinheiros, 940 - São Paulo/SP', 'reference' => null],
                ],
            ],
            [
                'name' => 'Studio Bella Unhas',
                'slug' => 'manicure',
                'locations_enabled' => false,
                'segment' => 'Manicure e Pedicure',
                'phone' => '(11) 3333-2020',
                'address' => 'Av. das Flores, 88 - São Paulo/SP',
                'primary_color' => '#EC4899',
                'secondary_color' => '#1E1B4B',
                'interval' => 45,
                'owner_name' => 'Bella Souza',
                'owner_email' => 'manicure@agenda.local',
                'recurrence' => [
                    'service' => 'Manicure Simples',
                    'customer' => 'Patrícia Moraes',
                    'phone' => '(11) 98444-2211',
                    'weekday' => CarbonImmutable::THURSDAY,
                    'time' => '14:30',
                ],
                'services' => [
                    ['name' => 'Manicure Simples', 'description' => 'Cutícula, lixamento e esmaltação.', 'price' => 40, 'slots' => 1, 'color' => '#EC4899'],
                    ['name' => 'Pedicure', 'description' => 'Tratamento completo dos pés.', 'price' => 50, 'slots' => 1, 'color' => '#F59E0B'],
                    ['name' => 'Mão e Pé', 'description' => 'Combo, ocupa dois horários seguidos.', 'price' => 80, 'slots' => 2, 'color' => '#06B6D4'],
                    ['name' => 'Alongamento em Gel', 'description' => 'Aplicação completa, ocupa três horários.', 'price' => 160, 'slots' => 3, 'color' => '#8B5CF6'],
                ],
                'locations' => [
                    ['name' => 'Studio', 'address' => 'Av. das Flores, 88 - São Paulo/SP', 'reference' => 'Sala 32'],
                ],
            ],
            [
                'name' => 'Cookies da Ju',
                'slug' => 'cookies',
                'locations_enabled' => true,
                'mode' => TenantMode::Produtos->value,
                'delivery_enabled' => true,
                'delivery_fee' => 12.00,
                'orders_per_window' => 8,
                'segment' => 'Confeitaria sob encomenda',
                'phone' => '(11) 3333-4040',
                'address' => 'Rua do Forno, 210 - São Paulo/SP',
                'primary_color' => '#0D9488',
                'secondary_color' => '#18181B',
                'interval' => 30,
                'owner_name' => 'Juliana Alencar',
                'owner_email' => 'cookies@agenda.local',
                'services' => [
                    ['name' => 'Cookie Chocolate Belga', 'description' => 'Massa amanteigada com gotas de chocolate 70%.', 'price' => 12, 'slots' => 1, 'color' => '#B45309'],
                    ['name' => 'Cookie Red Velvet', 'description' => 'Recheado com cream cheese.', 'price' => 14, 'slots' => 1, 'color' => '#DC2626'],
                    ['name' => 'Cookie Pistache', 'description' => 'Pistache siciliano e chocolate branco.', 'price' => 16, 'slots' => 1, 'color' => '#65A30D'],
                    ['name' => 'Caixa com 6 sortidos', 'description' => 'Você escolhe os sabores no campo de observações.', 'price' => 70, 'slots' => 1, 'color' => '#7C2D12'],
                ],
                'locations' => [
                    ['name' => 'Ateliê', 'address' => 'Rua do Forno, 210 - São Paulo/SP', 'reference' => 'Interfone 21'],
                ],
            ],
            [
                'name' => 'Performance Personal',
                'slug' => 'personal',
                'locations_enabled' => true,
                'segment' => 'Personal Trainer',
                'phone' => '(11) 3333-3030',
                'address' => 'Rua do Esporte, 45 - São Paulo/SP',
                'primary_color' => '#10B981',
                'secondary_color' => '#064E3B',
                'interval' => 60,
                'owner_name' => 'Thiago Costa',
                'owner_email' => 'personal@agenda.local',
                'services' => [
                    ['name' => 'Avaliação Física', 'description' => 'Bioimpedância e anamnese completa.', 'price' => 120, 'slots' => 1, 'color' => '#10B981'],
                    ['name' => 'Treino Individual', 'description' => 'Sessão personalizada de uma hora.', 'price' => 90, 'slots' => 1, 'color' => '#3B82F6'],
                    ['name' => 'Treino Dupla', 'description' => 'Sessão para duas pessoas, ocupa dois horários.', 'price' => 150, 'slots' => 2, 'color' => '#F97316'],
                ],
                'locations' => [
                    ['name' => 'Academia Performance', 'address' => 'Rua do Esporte, 45 - São Paulo/SP', 'reference' => null],
                    ['name' => 'Parque Ibirapuera', 'address' => 'Portão 7 - São Paulo/SP', 'reference' => 'Encontro na pista de corrida'],
                    ['name' => 'Atendimento em domicílio', 'address' => null, 'reference' => 'Confirmar endereço com o cliente'],
                ],
            ],
        ];
    }
}
