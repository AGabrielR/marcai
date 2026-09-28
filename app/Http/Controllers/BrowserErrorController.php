<?php

namespace App\Http\Controllers;

use App\Http\Requests\ErrorReport\StoreBrowserErrorRequest;
use App\Services\ErrorReportService;
use Illuminate\Http\Response;

class BrowserErrorController extends Controller
{
    public function __construct(protected ErrorReportService $reports) {}

    public function store(StoreBrowserErrorRequest $request): Response
    {
        $this->reports->recordBrowser($request->validated());

        return response()->noContent();
    }
}
