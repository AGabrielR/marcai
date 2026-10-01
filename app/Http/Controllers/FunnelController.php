<?php

namespace App\Http\Controllers;

use App\Enums\FunnelEvent;
use App\Services\FunnelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FunnelController extends Controller
{
    public function __construct(protected FunnelService $funnel) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event' => ['required', 'string', Rule::in(['visita', 'clique_apresentacao', 'clique_whatsapp'])],
            'origin' => ['nullable', 'string', 'max:60'],
            'referrer' => ['nullable', 'string', 'max:500'],
        ]);

        $source = $this->funnel->normalizeSource($data['origin'] ?? null, $data['referrer'] ?? null);

        if ($request->user()) {
            return response()->json(['source' => $source]);
        }

        $this->funnel->record(FunnelEvent::fromBrowser($data['event']), $source, $request->session()->getId());

        return response()->json(['source' => $source]);
    }
}
