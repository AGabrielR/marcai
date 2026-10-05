<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DeployService;
use App\Services\ErrorReportService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SystemHealthController extends Controller
{
    public function __construct(
        protected ErrorReportService $reports,
        protected DeployService $deploys,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Health/Index', [
            'day' => $this->reports->groups(24),
            'week' => $this->reports->groups(24 * 7),
            'failedJobs' => $this->reports->failedJobs(),
            'failedJobsCount' => $this->reports->failedJobsCount(),
            'retentionDays' => ErrorReportService::RETENTION_DAYS,
            'deploy' => $this->deploys->status(),
        ]);
    }

    public function requestDeploy(): RedirectResponse
    {
        $this->deploys->request(Auth::user());

        return back()->with('success', 'Pedido enviado. O servidor confere a cada 2 minutos e avisa no Telegram quando publicar.');
    }

    public function show(int $report): Response
    {
        return Inertia::render('Admin/Health/Show', [
            'report' => $this->reports->format($this->reports->findOrFail($report), withTrace: true),
        ]);
    }

    public function resolve(int $report): RedirectResponse
    {
        $this->reports->resolve($this->reports->findOrFail($report));

        return back()->with('success', 'Marcado como resolvido. Se acontecer de novo, ele volta para a lista.');
    }
}
