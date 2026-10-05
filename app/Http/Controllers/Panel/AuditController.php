<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public const FILTERS = ['recurso', 'acao', 'origem', 'quem', 'periodo'];

    public function __construct(
        protected AuditService $audit,
        protected TenantContext $context,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();
        $filters = $request->only(self::FILTERS);

        return Inertia::render('Panel/Audit/Index', [
            'entries' => $this->audit->search($filters, $tenant),
            'filters' => array_merge(array_fill_keys(self::FILTERS, ''), ['periodo' => '7'], array_filter($filters, fn ($value) => $value !== null)),
            'options' => $this->audit->options($tenant),
        ]);
    }
}
