<?php

namespace App\Http\Controllers;

use App\Http\Requests\Account\UpdateProfilePhotoRequest;
use App\Services\ProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfilePhotoController extends Controller
{
    public function __construct(protected ProfilePhotoService $photos) {}

    public function update(UpdateProfilePhotoRequest $request): RedirectResponse
    {
        $this->photos->setForUser($request->user(), $request->file('photo'));

        return back()->with('success', 'Foto atualizada.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->photos->setForUser($request->user(), null);

        return back()->with('success', 'Foto removida.');
    }
}
