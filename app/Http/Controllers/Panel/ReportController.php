<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\AccountingExportService;
use App\Services\ReportService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReportController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected ReportService $reports,
        protected AccountingExportService $exports,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();
        $period = $request->validate([
            'periodo' => ['nullable', 'string', Rule::in(array_keys(ReportService::PANEL_PERIODS))],
        ])['periodo'] ?? 'mes';

        return Inertia::render('Panel/Reports/Index', [
            'report' => $this->reports->forTenant($tenant, $period),
            'exportPeriods' => $this->exports->periods($tenant),
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        $tenant = $this->context->currentOrFail();
        $period = $request->validate([
            'periodo' => ['required', 'string', Rule::in(array_column($this->exports->periods($tenant), 'value'))],
        ])['periodo'];

        [$from, $to] = $this->exports->range($period);

        return response($this->exports->csv($tenant, $from, $to), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->exports->filename($tenant, $period).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function monthly(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();
        $months = collect($this->exports->periods($tenant))->where('monthly', true)->pluck('value')->all();
        $month = $request->validate([
            'mes' => ['required', 'string', Rule::in($months)],
        ])['mes'];

        return Inertia::render('Panel/Reports/Monthly', [
            'report' => $this->exports->monthly($tenant, $month),
        ]);
    }
}
