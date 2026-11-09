<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AnnouncementAudience;
use App\Enums\TenantMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Announcement\StorePlatformAnnouncementRequest;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Services\AnnouncementService;
use App\Support\BrazilianDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnouncementController extends Controller
{
    public function __construct(protected AnnouncementService $announcements) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Announcements/Index', [
            'announcements' => $this->announcements->getAll()
                ->map(fn (Announcement $announcement) => $this->summary($announcement))
                ->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Announcements/Create', [
            'audiences' => AnnouncementAudience::options(AnnouncementAudience::platformValues()),
            'modes' => array_map(
                fn (TenantMode $mode) => ['value' => $mode->value, 'label' => $mode->label()],
                TenantMode::cases()
            ),
        ]);
    }

    public function store(StorePlatformAnnouncementRequest $request): RedirectResponse
    {
        $this->announcements->publish($request->user(), null, $request->validated());

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', 'Comunicado enviado.');
    }

    public function show(int $announcement): Response
    {
        $announcement = $this->announcements->findOrFail($announcement);

        return Inertia::render('Admin/Announcements/Show', [
            'announcement' => $this->summary($announcement) + [
                'body' => $announcement->body,
                'link_url' => $announcement->link_url,
                'link_label' => $announcement->link_label,
                'attachments' => $this->announcements->formatAttachments($announcement, '/admin/comunicados'),
            ],
            'readers' => $this->announcements->readers($announcement)->map(fn (AnnouncementRecipient $recipient) => [
                'id' => $recipient->id,
                'name' => $recipient->user?->name ?? 'Acesso removido',
                'business' => $recipient->user ? ($recipient->user->tenant?->name ?? 'Vendedor') : null,
                'read_at' => BrazilianDate::dateTime($recipient->read_at),
            ])->values(),
        ]);
    }

    public function attachment(int $announcement, int $attachment): StreamedResponse
    {
        $found = $this->announcements->findOrFail($announcement);

        return $this->announcements->attachmentResponse($this->announcements->attachment($found, $attachment));
    }

    public function destroy(int $announcement): RedirectResponse
    {
        $this->announcements->delete($this->announcements->findOrFail($announcement));

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', 'Comunicado removido. Ele some do sino de quem recebeu.');
    }

    protected function summary(Announcement $announcement): array
    {
        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'excerpt' => Str::limit($announcement->body, 120),
            'audience' => $announcement->audience->label(),
            'mode' => $announcement->mode?->label(),
            'highlight' => $announcement->highlight,
            'published_at' => BrazilianDate::dateTime($announcement->published_at),
            'recipients' => (int) $announcement->recipients_count,
            'read' => (int) $announcement->read_count,
            'attachments_count' => (int) $announcement->attachments_count,
        ];
    }
}
