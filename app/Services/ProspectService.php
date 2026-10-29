<?php

namespace App\Services;

use App\Enums\ServicePlace;
use App\Enums\ProspectStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantMode;
use App\Models\BusinessHour;
use App\Models\Location;
use App\Models\ServiceArea;
use App\Models\Prospect;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianDate;
use App\Support\DemoTemplates;
use App\Support\Phone;
use App\Support\ProspectMessages;
use App\Support\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProspectService
{
    public const DEMO_DAYS = 14;

    public const NEW_PAGES_PER_WEEK = 40;

    public const SITE_PAGES_PER_WEEK = 15;

    public const FOLLOW_UP_AFTER_DAYS = [3, 5];

    public const DAILY_SEND_TIP = 25;

    public const IMPORT_MAX_LINES = 200;

    public const VIEW_WINDOW_MINUTES = 60;

    public const PLACEHOLDERS = ['{negocio}', '{nome}', '{link}', '{cidade}', '{meu_nome}', '{pagina}', '{tipo}', '{itens}', '{exemplo}', '{beneficio}', '{diferenciais}', '{sistema}', '{teste}', '{validade}', '{planos}', '{sair}'];

    public const CATEGORY_PATTERNS = [
        'arena' => '/\b(arena|quadras?|beach ?tennis|padel|society|futevolei|volei de praia|centro esportivo|complexo esportivo)\b/',
        'tatuagem' => '/\b(tatua\w*|tattoo\w*|piercing\w*|body ?piercer|bodypiercing)\b/',
        'barbearia' => '/\b(barbearia|barber\w*|barbeiro)\b/',
        'cilios' => '/\b(cilios|lash\w*)\b/',
        'unhas-domicilio' => '/\b(manicure|pedicure|unhas?|nails?)\b.*\b(domicili\w*|em casa)\b|\b(domicili\w*)\b.*\b(manicure|pedicure|unhas?|nails?)\b/',
        'unhas' => '/\b(manicure|pedicure|unhas?|nails?|esmalteria)\b/',
        'estetica' => '/\b(estetica|esteticista|sobrancelhas?|depilacao|micropigmentacao|spa)\b/',
        'psicologia' => '/\b(psicolog\w*)\b/',
        'nutricao' => '/\b(nutricionista|nutricao)\b/',
        'pet' => '/\b(pet ?shop|banho e tosa|pet)\b/',
        'crossfit' => '/\b(crossfit|cross ?training|cross ?fit|box de cross\w*|funcional|treinamento funcional|lpo)\b/',
        'academia' => '/\b(academia|gym|fitness|ginastica|musculacao|spinning|hidroginastica)\b/',
        'personal' => '/\b(personal|pilates)\b/',
        'confeitaria' => '/\b(confeitaria|doceria|bolos?|doces|brigadeiros?|cakes?|padaria)\b/',
        'marmitas' => '/\b(marmit\w*|restaurante|lanchonete|salgados?|comida caseira)\b/',
        'salao' => '/\b(salao|cabeleireir\w*|cabelos?|hair)\b/',
    ];

    public function __construct(
        protected TenantService $tenants,
        protected BillingService $billing,
        protected ProspectOptOutService $optOuts,
    ) {}

    public function query(User $user): Builder
    {
        return Prospect::query()
            ->with(['demo' => fn ($query) => $query->withCount('appointments'), 'user', 'views' => fn ($query) => $query->latest('id')])
            ->when(! $user->isAdmin(), fn (Builder $query) => $query->where('user_id', $user->id));
    }

    public function getAll(User $user, array $filters = []): Collection
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;

        return $this->query($user)
            ->when($status === 'abertos', fn (Builder $query) => $query->whereIn('status', [ProspectStatus::Novo, ProspectStatus::Contatado, ProspectStatus::Testou, ProspectStatus::Respondeu, ProspectStatus::Apresentacao]))
            ->when(is_numeric($status), fn (Builder $query) => $query->where('status', (int) $status))
            ->when($search !== '', function (Builder $query) use ($search) {
                $digits = Phone::digits($search);

                $query->where(function (Builder $inner) use ($search, $digits) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('instagram', 'like', '%'.ltrim(strtolower($search), '@').'%');

                    if ($digits !== null && strlen($digits) >= 4) {
                        $inner->orWhere('phone', 'like', "%{$digits}%");
                    }
                });
            })
            ->orderByRaw('next_follow_up_on is null')
            ->orderBy('next_follow_up_on')
            ->orderByDesc('updated_at')
            ->limit(500)
            ->get();
    }

    public function findOrFail(User $user, int $id): Prospect
    {
        return $this->query($user)->findOrFail($id);
    }

    public function create(User $user, array $data): Prospect
    {
        $data = $this->clean($data);

        if ($reason = $this->duplicateReason($user, $data['phone'] ?? null, $data['instagram'] ?? null)) {
            throw ValidationException::withMessages(['phone' => $reason]);
        }

        return Prospect::create($data + ['user_id' => $user->id, 'status' => ProspectStatus::Novo]);
    }

    public function update(User $user, Prospect $prospect, array $data): Prospect
    {
        $data = $this->clean($data);

        if ($reason = $this->duplicateReason($user, $data['phone'] ?? null, $data['instagram'] ?? null, $prospect->id)) {
            throw ValidationException::withMessages(['phone' => $reason]);
        }

        $nicheChanged = isset($data['niche']) && $data['niche'] !== $prospect->niche;

        $statusChosen = isset($data['status']) && (int) $data['status'] !== $prospect->status->value;
        $previousStatus = $prospect->status;

        if (array_key_exists('phone', $data) && Phone::normalize((string) $data['phone']) !== $prospect->phone) {
            $data['whatsapp_invalid'] = false;

            if ($prospect->status === ProspectStatus::Invalido && ! $statusChosen) {
                $data['status'] = ($prospect->contacted_at ? ProspectStatus::Contatado : ProspectStatus::Novo)->value;
            }
        }

        $instagram = array_key_exists('instagram', $data) ? $data['instagram'] : $prospect->instagram;

        if (($data['whatsapp_invalid'] ?? false) && ! $instagram && ! $statusChosen) {
            $data['status'] = ProspectStatus::Invalido->value;
        }

        if (isset($data['status'])) {
            $status = ProspectStatus::from((int) $data['status']);

            if (! $status->open()) {
                $data['next_follow_up_on'] = null;
            }

            if (! in_array($status, [ProspectStatus::Novo, ProspectStatus::Invalido], true) && ! $prospect->contacted_at) {
                $data['contacted_at'] = now();
            }
        }

        $prospect->update($data);

        if ($statusChosen && $prospect->status === ProspectStatus::NaoContatar) {
            $this->optOut($prospect, $user);
        } elseif ($statusChosen && $previousStatus === ProspectStatus::NaoContatar) {
            $this->optIn($prospect);
        }

        $demo = $prospect->demo;

        if ($demo && $demo->isProspectDemo()) {
            $demo->update(array_filter([
                'name' => $prospect->name,
                'primary_color' => $prospect->color,
            ]));

            if ($nicheChanged) {
                $this->applyTemplate($demo, DemoTemplates::get($prospect->niche));
            }
        }

        return $prospect->refresh();
    }

    public function delete(Prospect $prospect): void
    {
        DB::transaction(function () use ($prospect) {
            if ($prospect->demo && $prospect->demo->isProspectDemo()) {
                $this->tenants->delete($prospect->demo);
            }

            $prospect->delete();
        });
    }

    public function import(User $user, string $text, string $niche, ?string $city, bool $withDemo): array
    {
        $parsed = $this->parseText($text);
        $result = ['created' => 0, 'detected' => 0, 'duplicates' => [], 'invalid' => $parsed['invalid'], 'demos' => 0, 'without_demo' => 0];

        foreach (array_slice($parsed['entries'], 0, self::IMPORT_MAX_LINES) as $entry) {
            if ($reason = $this->duplicateReason($user, $entry['phone'], $entry['instagram'])) {
                $result['duplicates'][] = $entry['name'].' — '.$reason;

                continue;
            }

            $prospect = Prospect::create([
                'name' => $entry['name'],
                'phone' => $entry['phone'],
                'instagram' => $entry['instagram'],
                'user_id' => $user->id,
                'niche' => $entry['niche'] ?? $niche,
                'city' => ($entry['city'] ?? null) ?: ($city ?: null),
                'status' => ProspectStatus::Novo,
            ]);
            $result['created']++;
            $result['detected'] += isset($entry['niche']) ? 1 : 0;

            if (! $withDemo) {
                continue;
            }

            if ($this->pagesLeftThisWeek() <= 0) {
                $result['without_demo']++;

                continue;
            }

            $this->createDemo($prospect);
            $result['demos']++;
        }

        return $result;
    }

    public function parseText(string $text): array
    {
        $entries = [];
        $invalid = [];
        $block = null;
        $lines = array_slice(preg_split('/\R/', $text) ?: [], 0, self::IMPORT_MAX_LINES * 10);

        $close = function () use (&$block, &$entries, &$invalid) {
            if ($block === null) {
                return;
            }

            if ($block['phone'] || $block['instagram']) {
                $entries[] = [
                    'name' => $block['name'],
                    'phone' => $block['phone'],
                    'instagram' => $block['instagram'],
                    'niche' => $block['niche'] ?? $this->nicheFromCategory($block['name']),
                    'city' => $block['city'],
                ];
            } else {
                $invalid[] = Str::limit($block['name'], 60);
            }

            $block = null;
        };

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || preg_match('/^nome\b.*(telefone|whats|instagram)/i', $line)) {
                continue;
            }

            [$phone, $instagram, $rest] = $this->contactIn($line);
            $name = $this->cleanName($rest);
            $named = $name !== '' && ! $this->isNoise($name);

            if ($block !== null) {
                $block['seen']++;
                $block['niche'] ??= str_contains($line, '·') ? $this->nicheFromCategory(trim(explode('·', $line)[0])) : null;
                $block['city'] ??= $this->cityFromAddress($line);
            }

            if ($phone || $instagram) {
                if ($named) {
                    $close();
                    $entries[] = ['name' => Str::limit($name, 120, ''), 'phone' => $phone, 'instagram' => $instagram, 'niche' => $this->nicheFromCategory($name), 'city' => null];

                    continue;
                }

                if ($block !== null) {
                    $block['phone'] ??= $phone;
                    $block['instagram'] ??= $instagram;

                    continue;
                }

                $entries[] = ['name' => $instagram ? '@'.$instagram : Phone::format($phone), 'phone' => $phone, 'instagram' => $instagram, 'niche' => null, 'city' => null];

                continue;
            }

            if (! $named || ($block !== null && ($block['name'] === $name || (! $block['phone'] && ! $block['instagram'] && $block['seen'] <= 3)))) {
                continue;
            }

            $close();
            $block = ['name' => Str::limit($name, 120, ''), 'phone' => null, 'instagram' => null, 'niche' => null, 'city' => null, 'seen' => 0];
        }

        $close();

        return ['entries' => $entries, 'invalid' => $invalid];
    }

    public function parseLine(string $line): ?array
    {
        [$phone, $instagram, $rest] = $this->contactIn($line);

        if (! $phone && ! $instagram) {
            return null;
        }

        $name = $this->cleanName($rest);

        if ($name === '') {
            $name = $instagram ? '@'.$instagram : Phone::format($phone);
        }

        return ['name' => Str::limit($name, 120, ''), 'phone' => $phone, 'instagram' => $instagram];
    }

    protected function contactIn(string $line): array
    {
        $phone = null;
        $instagram = null;
        $rest = $line;

        if (preg_match('~(?:https?://)?(?:www\.)?instagram\.com/([A-Za-z0-9._]{2,30})/?~i', $rest, $match)
            || preg_match('~(?<![\w.])@([A-Za-z0-9._]{2,30})~', $rest, $match)) {
            $instagram = strtolower(rtrim($match[1], '.'));
            $rest = str_replace($match[0], ' ', $rest);
        }

        if (preg_match('/\+?\(?\d[\d\s().-]{8,}\d/', $rest, $match)) {
            $digits = Phone::normalize($match[0]);

            if ($digits !== null && strlen($digits) >= 10 && strlen($digits) <= 11) {
                $phone = $digits;
                $rest = str_replace($match[0], ' ', $rest);
            }
        }

        return [$phone, $instagram, $rest];
    }

    public function nicheFromCategory(string $text): ?string
    {
        $text = ' '.Str::lower(Str::ascii($text)).' ';

        if (mb_strlen($text) > 80) {
            return null;
        }

        foreach (self::CATEGORY_PATTERNS as $niche => $pattern) {
            if (preg_match($pattern, $text)) {
                return $niche;
            }
        }

        return null;
    }

    public function cityFromAddress(string $line): ?string
    {
        if (! preg_match('/,\s*([\p{L}][\p{L} \'.]{1,40}?)\s+-\s+([A-Z]{2})\b/u', $line, $match)) {
            return null;
        }

        return Str::limit(trim($match[1]), 60, '');
    }

    protected function cleanName(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace(["\t", ';', '|'], ' ', $text)), " ,-–—:/()·⋅");
    }

    protected function isNoise(string $text): bool
    {
        if (! preg_match('/\p{L}.*\p{L}/u', $text) || mb_strlen($text) > 100 || str_contains($text, '·') || str_contains($text, '⋅')) {
            return true;
        }

        return (bool) preg_match(
            '/^(\d[,.]\d|\(\d|nenhuma avalia|sem avalia|aberto|fechad|fecha\b|abre\b|rotas|site\b|website|ligar|compartilhar|salvar|resultados|patrocinad|agendar|agende|pedir|fazer pedido|reservar|retirada|entrega|ver mais|esta é uma|temporariamente|permanentemente|menu|cardápio|visão geral|avaliações|sobre\b|enviar para|sugerir|reivindicar|horário|r\.\s|rua\s|av\.\s|avenida\s|alameda\s|travessa\s|rod\.\s|[23456789CFGHJMPQRVWX]{4,}\+[23456789CFGHJMPQRVWX]{2,})/iu',
            $text
        );
    }

    public function duplicateReason(User $user, ?string $phone, ?string $instagram, ?int $ignoreId = null): ?string
    {
        $phone = $phone ? Phone::normalize($phone) : null;
        $instagram = Prospect::normalizeInstagram($instagram);

        if (! $phone && ! $instagram) {
            return null;
        }

        $own = $ignoreId ? Prospect::query()->find($ignoreId) : null;
        $newPhone = $phone && $phone !== $own?->phone ? $phone : null;
        $newInstagram = $instagram && $instagram !== $own?->instagram ? $instagram : null;

        if (($newPhone || $newInstagram) && $this->optOuts->isBlocked($newPhone, $newInstagram)) {
            return 'pediu para não receber mensagens do Marcaí';
        }

        $existing = Prospect::query()
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->where(function (Builder $query) use ($phone, $instagram) {
                if ($phone) {
                    $query->orWhere('phone', $phone);
                }

                if ($instagram) {
                    $query->orWhere('instagram', $instagram);
                }
            })
            ->first();

        if ($existing) {
            return $existing->user_id === $user->id ? 'já está na sua lista' : 'já está na lista de outra pessoa da equipe';
        }

        if ($phone) {
            $isClient = Tenant::query()
                ->counted()
                ->whereNotNull('phone')
                ->get(['id', 'phone'])
                ->contains(fn (Tenant $tenant) => Phone::normalize($tenant->phone) === $phone);

            if ($isClient) {
                return 'já é cliente do Marcaí';
            }
        }

        return null;
    }

    public function optOut(Prospect $prospect, ?User $user): void
    {
        $this->optOuts->block($prospect, $user);

        $prospect->forceFill(['next_follow_up_on' => null])->save();

        if ($prospect->demo && $prospect->demo->isProspectDemo()) {
            $prospect->demo->update(['active' => false]);
        }
    }

    public function optIn(Prospect $prospect): void
    {
        $this->optOuts->unblock($prospect->phone, $prospect->instagram);

        $demo = $prospect->demo;

        if ($demo && $demo->isProspectDemo() && $demo->demo_expires_on && ! $demo->demo_expires_on->lt(today())) {
            $demo->update(['active' => true]);
        }
    }

    protected function existingContact(?string $phone, ?string $instagram): bool
    {
        $phone = $phone ? Phone::normalize($phone) : null;
        $instagram = Prospect::normalizeInstagram($instagram);

        return Prospect::query()
            ->where(function (Builder $query) use ($phone, $instagram) {
                $query->whereRaw('1 = 0');

                if ($phone) {
                    $query->orWhere('phone', $phone);
                }

                if ($instagram) {
                    $query->orWhere('instagram', $instagram);
                }
            })
            ->exists();
    }

    public function siteOwner(?int $sellerId = null): ?User
    {
        $seller = $sellerId
            ? User::query()->whereKey($sellerId)->where('active', true)->whereIn('role', [\App\Enums\UserRole::Vendedor->value, \App\Enums\UserRole::Admin->value])->first()
            : null;

        return $seller ?? User::query()->where('role', \App\Enums\UserRole::Admin->value)->where('active', true)->orderBy('id')->first();
    }

    public function sitePagesLeftThisWeek(): int
    {
        $created = Prospect::query()
            ->where('source', \App\Enums\ProspectSource::Site->value)
            ->whereNotNull('demo_tenant_id')
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        return max(0, min(self::SITE_PAGES_PER_WEEK - $created, $this->pagesLeftThisWeek()));
    }

    public function requestFromSite(array $data, ?int $sellerId = null): array
    {
        $owner = $this->siteOwner($sellerId);
        $data = $this->clean(collect($data)->only(['name', 'contact_name', 'phone', 'instagram', 'city', 'niche'])->all());

        if ($this->optOuts->isBlocked($data['phone'] ?? null, $data['instagram'] ?? null) && ! $this->existingContact($data['phone'] ?? null, $data['instagram'] ?? null)) {
            $this->optOuts->unblock($data['phone'] ?? null, $data['instagram'] ?? null);
        }

        if (! $owner || $this->duplicateReason($owner, $data['phone'] ?? null, $data['instagram'] ?? null)) {
            return ['status' => 'known', 'url' => null, 'prospect' => null];
        }

        $prospect = Prospect::create($data + [
            'user_id' => $owner->id,
            'status' => ProspectStatus::Novo,
            'source' => \App\Enums\ProspectSource::Site,
            'contacted_at' => now(),
        ]);

        if ($this->sitePagesLeftThisWeek() < 1) {
            return ['status' => 'queued', 'url' => null, 'prospect' => $prospect];
        }

        $demo = $this->createDemo($prospect);

        return ['status' => 'created', 'url' => $demo->url, 'prospect' => $prospect->refresh()];
    }

    public function pagesLeftThisWeek(): int
    {
        $created = Tenant::withTrashed()->where('created_at', '>=', now()->subDays(7))->count();

        return max(0, self::NEW_PAGES_PER_WEEK - $created);
    }

    public function createDemo(Prospect $prospect, ?UploadedFile $logo = null): Tenant
    {
        if ($prospect->demo) {
            return $prospect->demo;
        }

        if ($this->pagesLeftThisWeek() <= 0) {
            throw ValidationException::withMessages([
                'demo' => 'Já foram criadas '.self::NEW_PAGES_PER_WEEK.' páginas nos últimos 7 dias. É o limite de certificados de segurança por semana; as próximas liberam em alguns dias.',
            ]);
        }

        $template = DemoTemplates::get($prospect->niche);

        return DB::transaction(function () use ($prospect, $template, $logo) {
            $products = $template['mode'] === TenantMode::Produtos;
            $slug = rtrim(Str::limit(Str::slug(str_replace('@', ' ', $prospect->name)), 40, ''), '-') ?: 'pagina';

            $tenant = $this->tenants->create([
                'name' => $prospect->name,
                'slug' => $slug,
                'segment' => $template['segment'],
                'mode' => $template['mode']->value,
                'phone' => $prospect->phone,
                'is_demo' => true,
                'active' => true,
                'primary_color' => $prospect->color ?: $template['color'],
                'secondary_color' => '#18181B',
                'timezone' => self::timezoneFor($prospect->phone),
                'slot_interval_minutes' => $template['slot_interval'],
                'min_notice_minutes' => $template['min_notice'] ?? 60,
                'max_advance_days' => 30,
                'delivery_enabled' => $products,
                'delivery_fee' => $template['delivery_fee'] ?? null,
                'orders_per_window' => 6,
                'payment_alerts_enabled' => false,
            ]);

            $tenant->forceFill(['demo_expires_on' => now()->addDays(self::DEMO_DAYS)->toDateString()])->save();
            $this->applyTemplate($tenant, $template);

            if ($logo) {
                $this->tenants->updateAppearance($tenant, [], $logo);
            }

            $prospect->update(['demo_tenant_id' => $tenant->id]);

            return $tenant->refresh();
        });
    }

    public function applyTemplate(Tenant $tenant, array $template): void
    {
        $products = $template['mode'] === TenantMode::Produtos;

        $tenant->update([
            'segment' => $template['segment'],
            'mode' => $template['mode']->value,
            'slot_interval_minutes' => $template['slot_interval'],
            'min_notice_minutes' => $template['min_notice'] ?? 60,
            'delivery_enabled' => $products,
            'delivery_fee' => $template['delivery_fee'] ?? null,
            'locations_enabled' => ! empty($template['locations']),
            'home_service_enabled' => ! empty($template['areas']),
        ]);

        BusinessHour::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->forceDelete();
        Service::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->forceDelete();
        Location::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->forceDelete();
        ServiceArea::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->forceDelete();

        foreach ($template['areas'] ?? [] as $index => [$name, $minutes, $fee]) {
            ServiceArea::withoutGlobalScope('tenant')->create([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'travel_minutes' => $minutes,
                'fee' => $fee,
                'active' => true,
                'sort_order' => $index + 1,
            ]);
        }

        foreach ($template['locations'] ?? [] as $index => [$name, $reference]) {
            Location::withoutGlobalScope('tenant')->create([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'slug' => Str::slug($name),
                'reference' => $reference,
                'active' => true,
                'sort_order' => $index + 1,
            ]);
        }

        foreach ($template['hours'] as [$weekdays, $opens, $closes]) {
            foreach ($weekdays as $weekday) {
                BusinessHour::withoutGlobalScope('tenant')->create([
                    'tenant_id' => $tenant->id,
                    'weekday' => $weekday,
                    'opens_at' => $opens.':00',
                    'closes_at' => $closes.':00',
                    'active' => true,
                ]);
            }
        }

        foreach ($template['items'] as $index => $item) {
            [$name, $description, $price, $slots] = $item;

            Service::withoutGlobalScope('tenant')->create([
                'tenant_id' => $tenant->id,
                'image_path' => DemoTemplates::photoPath($item[4] ?? null),
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $description,
                'price' => $price,
                'slots' => $products ? 1 : $slots,
                'quote_form' => $item[5] ?? null,
                'capacity' => $products || ! empty($template['areas']) ? null : ($item[6] ?? null),
                'place' => ! $products && ! empty($template['areas']) ? ($template['place'] ?? ServicePlace::Escolha) : ServicePlace::NoLocal,
                'color' => $tenant->primary_color,
                'active' => true,
                'sort_order' => $index + 1,
            ]);
        }

        app(AvailabilityService::class)->bumpVersion($tenant);
    }

    public function updateLogo(Prospect $prospect, ?UploadedFile $logo, bool $remove = false): void
    {
        $demo = $prospect->demo;

        if (! $demo || ! $demo->isProspectDemo()) {
            return;
        }

        $this->tenants->updateAppearance($demo, [], $logo, $remove);
    }

    public function renewDemo(Prospect $prospect): Tenant
    {
        $demo = $prospect->demo;

        abort_unless($demo && $demo->isProspectDemo(), 404);

        $demo->forceFill([
            'demo_expires_on' => now()->addDays(self::DEMO_DAYS)->toDateString(),
            'active' => true,
        ])->save();

        return $demo->refresh();
    }

    public function recordDemoView(Tenant $tenant, \Illuminate\Http\Request $request): bool
    {
        if (! $tenant->isProspectDemo() || $request->user() || \App\Support\TeamDevice::is($request)) {
            return false;
        }

        if (preg_match('/bot|crawl|spider|preview|facebookexternalhit|whatsapp|headless/i', (string) $request->userAgent())) {
            return false;
        }

        $key = 'demo-view:'.$tenant->id.':'.sha1($request->session()->getId());

        if (! \Illuminate\Support\Facades\Cache::add($key, true, now()->addMinutes(self::VIEW_WINDOW_MINUTES))) {
            return false;
        }

        $prospect = Prospect::query()->where('demo_tenant_id', $tenant->id)->first();

        if (! $prospect || ! $prospect->contacted_at) {
            return false;
        }

        $prospect->increment('demo_views', 1, array_filter([
            'demo_first_viewed_at' => $prospect->demo_first_viewed_at ? null : now(),
            'demo_last_viewed_at' => now(),
        ]));

        $prospect->views()->create(['device' => Str::limit(\App\Support\UserAgent::describe($request->userAgent()), 80, '')]);

        return true;
    }

    public function expireDemos(): int
    {
        $expired = Tenant::query()
            ->where('is_demo', true)
            ->where('active', true)
            ->whereNotNull('demo_expires_on')
            ->whereDate('demo_expires_on', '<', now()->toDateString())
            ->get();

        $expired->each(fn (Tenant $tenant) => $this->tenants->toggleActive($tenant));

        return $expired->count();
    }

    public function convert(User $user, Prospect $prospect, array $data): Tenant
    {
        return DB::transaction(function () use ($user, $prospect, $data) {
            $tenant = $prospect->demo ?? $this->createDemo($prospect);

            $tenant->forceFill([
                'is_demo' => false,
                'demo_expires_on' => null,
                'active' => true,
            ])->save();

            if (! $tenant->subscription) {
                $this->billing->create([
                    'tenant_id' => $tenant->id,
                    'plan_id' => $data['plan_id'],
                    'partner_id' => $user->isSeller() ? $user->partner_id : ($data['partner_id'] ?? null),
                    'status' => $data['subscription_status'] ?? SubscriptionStatus::Teste->value,
                    'cycle' => $data['subscription_cycle'] ?? null,
                    'started_on' => now()->toDateString(),
                ]);
            }

            $prospect->update(['status' => ProspectStatus::Fechou, 'next_follow_up_on' => null]);

            return $tenant->refresh();
        });
    }

    public function messages(User $user): array
    {
        return ProspectMessages::forUser($user->prospect_messages);
    }

    public function saveMessages(User $user, array $variants): void
    {
        $user->forceFill(['prospect_messages' => ProspectMessages::toStore($variants)])->save();
    }

    public function messageFor(Prospect $prospect, User $user, array $variants, string $channel): ?string
    {
        $key = $this->messageKey($prospect);
        $template = $key ? ProspectMessages::pick($variants, $key, $channel, $prospect->niche, (int) $prospect->id) : null;

        if ($template === null || (str_contains($template, '{link}') && ! $prospect->demo)) {
            return null;
        }

        return $this->render($template, $prospect, $user);
    }

    public function nextKind(Prospect $prospect): ?string
    {
        return match (true) {
            $prospect->status === ProspectStatus::Novo && $prospect->source === \App\Enums\ProspectSource::Site => 'requested',
            $prospect->status === ProspectStatus::Novo => 'first',
            $prospect->status === ProspectStatus::Testou => $prospect->tested_at && (! $prospect->last_contact_at || $prospect->last_contact_at->lessThan($prospect->tested_at)) ? 'tested' : null,
            $prospect->status === ProspectStatus::Contatado && $prospect->follow_ups < count(self::FOLLOW_UP_AFTER_DAYS) => 'follow_up',
            default => null,
        };
    }

    public function isDue(Prospect $prospect): bool
    {
        $kind = $this->nextKind($prospect);

        if ($kind === null) {
            return false;
        }

        if ($kind === 'follow_up' && (! $prospect->next_follow_up_on || $prospect->next_follow_up_on->isAfter(today()))) {
            return false;
        }

        return ($prospect->phone !== null && ! $prospect->whatsapp_invalid) || $prospect->instagram !== null;
    }

    public function render(string $template, Prospect $prospect, User $user): string
    {
        $demo = $prospect->demo;
        $products = DemoTemplates::get($prospect->niche)['mode'] === TenantMode::Produtos;

        $values = [
            '{negocio}' => $prospect->name,
            '{nome}' => $prospect->contact_name ?: $prospect->name,
            '{link}' => $demo?->url ?? '',
            '{cidade}' => $prospect->city ?? '',
            '{meu_nome}' => Str::of($user->name)->before(' ')->toString() ?: $user->name,
            '{pagina}' => $products ? 'página de pedidos' : 'página de agendamento',
            '{tipo}' => $products ? 'pedidos e encomendas' : 'agendamento',
            '{itens}' => $products ? 'produtos' : 'serviços',
            '{exemplo}' => DemoTemplates::get($prospect->niche)['example'],
            '{beneficio}' => $products
                ? 'o cliente monta o pedido, escolhe o dia e se retira ou recebe em casa, sem ficar trocando mensagem'
                : 'o cliente escolhe o serviço, o dia e o horário sozinho, sem esperar você responder no WhatsApp',
            '{diferenciais}' => collect(self::pitch($products))->map(fn (string $line) => '• '.$line)->implode("\n"),
            '{sistema}' => $prospect->current_system ?: 'outro sistema',
            '{teste}' => $this->lastTest($prospect),
            '{validade}' => $demo?->demo_expires_on ? $demo->demo_expires_on->format('d/m') : '',
            '{planos}' => self::plansUrl(),
            '{sair}' => ProspectMessages::OPT_OUT_SENTENCE,
        ];

        $text = strtr($template, $values);

        return trim(preg_replace("/[ \t]+\n/", "\n", preg_replace('/[ \t]{2,}/', ' ', $text)));
    }

    public static function plansUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/?origem=prospeccao#planos';
    }

    public function markTested(Tenant $tenant): ?Prospect
    {
        if (! $tenant->isProspectDemo()) {
            return null;
        }

        $prospect = Prospect::query()->where('demo_tenant_id', $tenant->id)->first();

        if (! $prospect || ! $prospect->contacted_at) {
            return null;
        }

        $data = ['tested_at' => now()];

        if (in_array($prospect->status, [ProspectStatus::Novo, ProspectStatus::Contatado, ProspectStatus::Testou], true)) {
            $data['status'] = ProspectStatus::Testou;
            $data['next_follow_up_on'] = today()->toDateString();
        }

        $prospect->update($data);

        return $prospect->refresh();
    }

    protected function lastTest(Prospect $prospect): string
    {
        if (! $prospect->demo) {
            return '';
        }

        $test = $this->demoTests($prospect->demo)[0] ?? null;

        return $test ? $test['what'].' para '.$test['when'] : '';
    }

    public function ensureDemoOwner(Tenant $tenant): User
    {
        return $tenant->users()->where('role', \App\Enums\UserRole::Cliente->value)->orderBy('id')->first()
            ?? User::create([
                'tenant_id' => $tenant->id,
                'name' => $tenant->name,
                'email' => null,
                'phone' => null,
                'password' => Str::password(24),
                'role' => \App\Enums\UserRole::Cliente,
                'active' => true,
            ]);
    }

    public function panelLink(Prospect $prospect, User $user): string
    {
        $demo = $prospect->demo;

        if (! $demo || ! $demo->isProspectDemo()) {
            throw ValidationException::withMessages(['demo' => 'Este contato não tem página de demonstração.']);
        }

        if (! $demo->active) {
            throw ValidationException::withMessages(['demo' => 'A página saiu do ar. Use "Mais '.self::DEMO_DAYS.' dias" para voltar com ela.']);
        }

        $this->ensureDemoOwner($demo);

        $link = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'panel.impersonate',
            now()->addSeconds(60),
            ['tenant' => $demo->id, 'admin' => $user->id],
            absolute: false,
        );

        return rtrim($demo->url, '/').$link;
    }

    public function canEnterDemo(User $user, Tenant $tenant): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isSeller()
            && $tenant->isProspectDemo()
            && Prospect::query()->where('demo_tenant_id', $tenant->id)->where('user_id', $user->id)->exists();
    }

    public function demoTests(Tenant $tenant): array
    {
        return \App\Models\Appointment::query()
            ->withoutGlobalScope('tenant')
            ->with(['service', 'items'])
            ->where('tenant_id', $tenant->id)
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (\App\Models\Appointment $appointment) => [
                'id' => $appointment->id,
                'when' => BrazilianDate::date($appointment->scheduled_date).' às '.substr((string) $appointment->start_time, 0, 5),
                'what' => $appointment->items->isNotEmpty()
                    ? $appointment->items->map(fn ($item) => $item->quantity.'x '.$item->name)->implode(', ')
                    : $appointment->service?->name,
                'fulfillment' => $appointment->fulfillment?->label(),
                'customer' => $appointment->customer_name,
                'phone' => $appointment->customer_phone,
                'status' => $appointment->status->label(),
                'created_at' => BrazilianDate::dateTime($appointment->created_at),
            ])
            ->all();
    }

    public static function pitch(bool $products): array
    {
        return $products
            ? [
                'o cliente faz o pedido sem criar conta, sem senha e sem baixar aplicativo',
                'a página tem o seu logo, as suas cores e a foto de cada produto',
                'ele escolhe o dia e se retira ou recebe em casa, e quem volta repete o último pedido com um toque',
                'você recebe o aviso no celular na hora, e manda a confirmação e a cobrança pelo WhatsApp com um toque',
            ]
            : [
                'o cliente agenda sem criar conta, sem senha e sem baixar aplicativo',
                'a página tem o seu logo e as suas cores, e abre rápido no celular',
                'quem volta repete o último horário com um toque',
                'você recebe o aviso no celular na hora, e cada profissional tem a própria agenda',
            ];
    }

    public function messageKey(Prospect $prospect): ?string
    {
        $kind = $this->nextKind($prospect);

        return $kind === 'first' && $prospect->uses_other_system ? 'switch' : $kind;
    }

    public function demoProps(Tenant $tenant): array
    {
        $prospect = Prospect::query()->with('user')->where('demo_tenant_id', $tenant->id)->first();
        $phone = WhatsAppMessage::normalizePhone($prospect?->user?->phone) ?? WhatsAppMessage::normalizePhone((string) config('app.contact_phone'));
        $text = 'Oi! Vi a página de demonstração de '.$tenant->name.' e quero saber como fica no meu negócio.';

        return [
            'pitch' => self::pitch($tenant->sellsProducts()),
            'contact_url' => $phone ? 'https://wa.me/'.$phone.'?text='.rawurlencode($text) : null,
        ];
    }

    public function markSent(Prospect $prospect): Prospect
    {
        $kind = $this->nextKind($prospect);

        if ($kind === null || ($prospect->last_contact_at && $prospect->last_contact_at->greaterThan(now()->subMinute()))) {
            return $prospect;
        }

        $today = CarbonImmutable::today();

        if ($kind === 'tested') {
            $prospect->update(['last_contact_at' => now(), 'next_follow_up_on' => null]);

            return $prospect->refresh();
        }

        if ($kind === 'first' || $kind === 'requested') {
            $prospect->update([
                'status' => ProspectStatus::Contatado,
                'contacted_at' => $prospect->contacted_at ?? now(),
                'last_contact_at' => now(),
                'next_follow_up_on' => $today->addDays(self::FOLLOW_UP_AFTER_DAYS[0])->toDateString(),
            ]);

            return $prospect->refresh();
        }

        $done = $prospect->follow_ups + 1;
        $next = self::FOLLOW_UP_AFTER_DAYS[$done] ?? null;

        $prospect->update([
            'follow_ups' => $done,
            'last_contact_at' => now(),
            'next_follow_up_on' => $next ? $today->addDays($next)->toDateString() : null,
        ]);

        return $prospect->refresh();
    }

    public function sentToday(User $user): int
    {
        return Prospect::query()
            ->where('user_id', $user->id)
            ->where('last_contact_at', '>=', now()->startOfDay())
            ->count();
    }

    public function metrics(User $user, Collection $prospects): array
    {
        return [
            'due' => $prospects->filter(fn (Prospect $prospect) => $this->isDue($prospect))->count(),
            'waiting' => $prospects->where('status', ProspectStatus::Contatado)->count(),
            'talking' => $prospects->whereIn('status', [ProspectStatus::Respondeu, ProspectStatus::Apresentacao])->count(),
            'closed' => $prospects->where('status', ProspectStatus::Fechou)->count(),
            'sent_today' => $this->sentToday($user),
            'daily_tip' => self::DAILY_SEND_TIP,
            'pages_left' => $this->pagesLeftThisWeek(),
            'pages_per_week' => self::NEW_PAGES_PER_WEEK,
        ];
    }

    public function format(Prospect $prospect, User $user, array $messages): array
    {
        $demo = $prospect->demo;
        $kind = $this->nextKind($prospect);
        $whatsapp = $prospect->whatsapp_invalid ? null : WhatsAppMessage::normalizePhone($prospect->phone);
        $texts = array_filter([
            'whatsapp' => $whatsapp ? $this->messageFor($prospect, $user, $messages, 'whatsapp') : null,
            'instagram' => $prospect->instagram ? $this->messageFor($prospect, $user, $messages, 'instagram') : null,
        ]);
        $message = $texts['whatsapp'] ?? $texts['instagram'] ?? null;

        return [
            'id' => $prospect->id,
            'name' => $prospect->name,
            'contact_name' => $prospect->contact_name,
            'phone' => Phone::format($prospect->phone),
            'instagram' => $prospect->instagram,
            'city' => $prospect->city,
            'niche' => $prospect->niche,
            'niche_label' => DemoTemplates::get($prospect->niche)['label'],
            'color' => $prospect->color ?: DemoTemplates::get($prospect->niche)['color'],
            'notes' => $prospect->notes,
            'uses_other_system' => $prospect->uses_other_system,
            'whatsapp_invalid' => $prospect->whatsapp_invalid,
            'current_system' => $prospect->current_system,
            'status' => $prospect->status->value,
            'from_site' => $prospect->source === \App\Enums\ProspectSource::Site,
            'status_label' => $prospect->status->label(),
            'status_color' => $prospect->status->color(),
            'follow_ups' => $prospect->follow_ups,
            'views' => $prospect->demo_views,
            'last_viewed_at' => BrazilianDate::dateTime($prospect->demo_last_viewed_at),
            'opens' => $prospect->views->take(10)->map(fn (\App\Models\ProspectView $view) => [
                'id' => $view->id,
                'when' => BrazilianDate::dateTime($view->created_at),
                'device' => $view->device,
            ])->values()->all(),
            'contacted_at' => BrazilianDate::date($prospect->contacted_at),
            'last_contact_at' => BrazilianDate::dateTime($prospect->last_contact_at),
            'next_follow_up_on' => $prospect->next_follow_up_on?->toDateString(),
            'next_follow_up_label' => BrazilianDate::date($prospect->next_follow_up_on),
            'owner' => $user->isAdmin() && $prospect->user_id !== $user->id ? $prospect->user?->name : null,
            'kind' => $kind,
            'due' => $this->isDue($prospect),
            'message' => $message,
            'messages' => $texts,
            'whatsapp' => $whatsapp,
            'whatsapp_url' => $whatsapp ? 'https://wa.me/'.$whatsapp.(isset($texts['whatsapp']) ? '?text='.rawurlencode($texts['whatsapp']) : '') : null,
            'instagram_url' => $prospect->instagram ? 'https://ig.me/m/'.$prospect->instagram : null,
            'instagram_profile_url' => $prospect->instagram ? 'https://www.instagram.com/'.$prospect->instagram : null,
            'demo' => $demo ? [
                'id' => $demo->id,
                'url' => $demo->url,
                'display' => preg_replace('~^https?://~', '', $demo->url),
                'is_demo' => $demo->isProspectDemo(),
                'active' => $demo->active,
                'expires_on' => BrazilianDate::date($demo->demo_expires_on),
                'bookings' => (int) ($demo->appointments_count ?? 0),
                'tests' => ($demo->appointments_count ?? 0) > 0 ? $this->demoTests($demo) : [],
                'logo_url' => $demo->logo_url,
            ] : null,
        ];
    }

    public static function timezoneFor(?string $phone): string
    {
        $area = substr((string) Phone::normalize($phone), 0, 2);

        return match ($area) {
            '65', '66', '67' => 'America/Campo_Grande',
            '68' => 'America/Rio_Branco',
            '69' => 'America/Porto_Velho',
            '92', '97' => 'America/Manaus',
            '95' => 'America/Boa_Vista',
            default => 'America/Sao_Paulo',
        };
    }

    protected function clean(array $data): array
    {
        if (array_key_exists('uses_other_system', $data) && ! $data['uses_other_system']) {
            $data['current_system'] = null;
        }

        foreach (['contact_name', 'city', 'notes', 'instagram', 'phone', 'color', 'current_system'] as $key) {
            if (array_key_exists($key, $data) && trim((string) $data[$key]) === '') {
                $data[$key] = null;
            }
        }

        return $data;
    }
}
