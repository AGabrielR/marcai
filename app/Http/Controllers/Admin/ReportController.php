<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Services\ReviewService;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reports,
        protected ReviewService $reviews,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Reports', [
            'report' => $this->reports->forPlatform(),
            'reviews' => $this->reviews->forPlatform(),
        ]);
    }
}
