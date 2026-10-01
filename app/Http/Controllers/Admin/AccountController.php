<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePixRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function edit(): Response
    {
        $partner = Auth::user()->sellsForPartner() ? Auth::user()->partner : null;

        return Inertia::render('Admin/Account', [
            'pix' => $partner ? ['key' => $partner->pix_key, 'name' => $partner->pix_name] : null,
        ]);
    }

    public function updatePix(UpdatePixRequest $request): RedirectResponse
    {
        $request->user()->partner->update($request->validated());

        return back()->with('success', 'Chave Pix salva. É nela que você recebe as comissões.');
    }
}
