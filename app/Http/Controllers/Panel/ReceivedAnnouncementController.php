<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\AnnouncementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceivedAnnouncementController extends Controller
{
    public function __construct(protected AnnouncementService $announcements) {}

    public function open(Request $request, int $announcement): RedirectResponse
    {
        $this->announcements->findForRecipient($request->user(), $announcement);

        return redirect()->route('panel.dashboard', ['comunicado' => $announcement]);
    }

    public function attachment(Request $request, int $announcement, int $attachment): StreamedResponse
    {
        $found = $this->announcements->findForRecipient($request->user(), $announcement);

        return $this->announcements->attachmentResponse($this->announcements->attachment($found, $attachment));
    }

    public function read(Request $request, int $announcement): RedirectResponse
    {
        $this->announcements->markRead($request->user(), $announcement);

        return back();
    }
}
