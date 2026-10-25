<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccessEvent;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\AccessLogService;
use App\Services\AuditService;
use App\Services\FunnelService;
use App\Services\PresenceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccessController extends Controller
{
    public function __construct(
        protected PresenceService $presence,
        protected AccessLogService $logs,
        protected FunnelService $funnel,
        protected AuditService $audit,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['tipo', 'negocio', 'busca', 'periodo']);
        $auditFilters = $request->only(['recurso', 'acao', 'origem', 'quem', 'negocio', 'periodo', 'escopo', 'situacao']);
        $tab = in_array($request->query('aba'), ['registro', 'funil', 'alteracoes'], true) ? $request->query('aba') : 'agora';
        $days = (int) $request->query('dias', 30);

        return Inertia::render('Admin/Access/Index', [
            'tab' => $tab,
            'online' => fn () => $this->presence->snapshot(),
            'logs' => fn () => $tab === 'registro' ? $this->logs->search($filters) : null,
            'funnel' => fn () => $tab === 'funil' ? $this->funnel->report($days) : null,
            'audit' => fn () => $tab === 'alteracoes' ? $this->audit->search($auditFilters) : null,
            'auditFilters' => array_merge(['recurso' => '', 'acao' => '', 'origem' => '', 'quem' => '', 'negocio' => '', 'periodo' => '7', 'escopo' => 'clientes', 'situacao' => ''], array_filter($auditFilters, fn ($value) => $value !== null)),
            'auditOptions' => fn () => $tab === 'alteracoes' ? $this->audit->options() : null,
            'funnelPeriods' => FunnelService::PERIODS,
            'filters' => [
                'tipo' => $filters['tipo'] ?? '',
                'negocio' => $filters['negocio'] ?? '',
                'busca' => $filters['busca'] ?? '',
                'periodo' => $filters['periodo'] ?? '7',
            ],
            'events' => collect(AccessEvent::cases())->map(fn (AccessEvent $event) => ['value' => $event->value, 'label' => $event->label()])->values(),
            'tenants' => fn () => Tenant::query()
                ->when($tab === 'alteracoes' && ($auditFilters['escopo'] ?? 'clientes') === 'clientes', fn ($query) => $query->whereNull('demo_expires_on'))
                ->orderBy('name')->get(['id', 'name'])->map(fn (Tenant $tenant) => ['id' => $tenant->id, 'name' => $tenant->name])->values(),
            'periods' => collect(AccessLogService::PERIODS)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values(),
            'retentionMonths' => AccessLogService::RETENTION_MONTHS,
        ]);
    }
}
