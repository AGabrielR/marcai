<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Services\ProspectService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DemoViewController extends Controller
{
    public function __invoke(Request $request, ProspectService $prospects): Response
    {
        $prospects->recordDemoView(app(TenantContext::class)->currentOrFail(), $request);

        return response()->noContent();
    }
}
