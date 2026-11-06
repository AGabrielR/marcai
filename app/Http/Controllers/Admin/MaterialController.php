<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MaterialService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MaterialController extends Controller
{
    public function __construct(protected MaterialService $materials) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Materials', [
            'materials' => $this->materials->all(),
        ]);
    }

    public function download(string $key, string $type): StreamedResponse
    {
        return $this->materials->download($key, $type);
    }

    public function guide(): Response
    {
        return Inertia::render('Admin/SellerGuide');
    }

    public function public(string $key): StreamedResponse|RedirectResponse
    {
        if ($moved = MaterialService::MOVED[$key] ?? null) {
            return redirect($moved, 301);
        }

        abort_unless($this->materials->isPublic($key), 404);

        return $this->materials->download($key, 'pdf', inline: true);
    }
}
