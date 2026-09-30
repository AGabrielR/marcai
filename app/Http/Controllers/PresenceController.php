<?php

namespace App\Http\Controllers;

use App\Services\PresenceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PresenceController extends Controller
{
    public function __construct(protected PresenceService $presence) {}

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'tab' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'path' => ['required', 'string', 'max:200', 'starts_with:/'],
            'visible' => ['sometimes', 'boolean'],
        ]);

        $this->presence->touch($data['tab'], $request, $data['path'], $request->boolean('visible', true));

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $data = $request->validate([
            'tab' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
        ]);

        $this->presence->leave($data['tab'], $request);

        return response()->noContent();
    }
}
