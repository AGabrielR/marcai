<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Services\ReviewService;
use App\Support\TenantContext;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected ReportService $reports,
        protected ReviewService $reviews,
    ) {}

    public function index(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Reports/Index', [
            'report' => $this->reports->forTenant($tenant),
            'reviews' => $this->reviews->forTenant($tenant),
        ]);
    }
}
