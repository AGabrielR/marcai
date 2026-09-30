<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccessEvent;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\AccessLogService;
use App\Services\PresenceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccessController extends Controller
{
    public function __construct(
        protected PresenceService $presence,
        protected AccessLogService $logs,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['tipo', 'negocio', 'busca', 'periodo']);
        $tab = $request->query('aba') === 'registro' ? 'registro' : 'agora';

        return Inertia::render('Admin/Access/Index', [
            'tab' => $tab,
            'online' => fn () => $this->presence->snapshot(),
            'logs' => fn () => $tab === 'registro' ? $this->logs->search($filters) : null,
            'filters' => [
                'tipo' => $filters['tipo'] ?? '',
                'negocio' => $filters['negocio'] ?? '',
                'busca' => $filters['busca'] ?? '',
                'periodo' => $filters['periodo'] ?? '7',
            ],
            'events' => collect(AccessEvent::cases())->map(fn (AccessEvent $event) => ['value' => $event->value, 'label' => $event->label()])->values(),
            'tenants' => fn () => Tenant::query()->orderBy('name')->get(['id', 'name'])->map(fn (Tenant $tenant) => ['id' => $tenant->id, 'name' => $tenant->name])->values(),
            'periods' => collect(AccessLogService::PERIODS)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values(),
            'retentionMonths' => AccessLogService::RETENTION_MONTHS,
        ]);
    }
}
