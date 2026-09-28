<?php

namespace App\Http\Controllers\Panel;

use App\Enums\AnnouncementAudience;
use App\Http\Controllers\Controller;
use App\Http\Requests\Announcement\StoreTeamAnnouncementRequest;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\TeamService;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnouncementController extends Controller
{
    public function __construct(
        protected AnnouncementService $announcements,
        protected TeamService $team,
        protected TenantContext $context,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Panel/Announcements/Index', [
            'announcements' => $this->announcements->getAll($this->context->currentOrFail())
                ->map(fn (Announcement $announcement) => $this->summary($announcement))
                ->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Panel/Announcements/Create', [
            'audiences' => AnnouncementAudience::options(AnnouncementAudience::teamValues()),
            'members' => $this->team->getAll()
                ->filter(fn (User $member) => $member->active)
                ->map(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'professional' => $member->professional?->name,
                ])
                ->values(),
        ]);
    }

    public function store(StoreTeamAnnouncementRequest $request): RedirectResponse
    {
        $this->announcements->publish($request->user(), $this->context->currentOrFail(), $request->validated());

        return redirect()
            ->route('panel.announcements.index')
            ->with('success', 'Comunicado enviado para a equipe.');
    }

    public function show(int $announcement): Response
    {
        $announcement = $this->announcements->findOrFail($announcement, $this->context->currentOrFail());

        return Inertia::render('Panel/Announcements/Show', [
            'announcement' => $this->summary($announcement) + [
                'body' => $announcement->body,
                'link_url' => $announcement->link_url,
                'link_label' => $announcement->link_label,
                'attachments' => $this->announcements->formatAttachments($announcement, '/painel/comunicados'),
            ],
            'readers' => $this->announcements->readers($announcement)->map(fn (AnnouncementRecipient $recipient) => [
                'id' => $recipient->id,
                'name' => $recipient->user?->name ?? 'Acesso removido',
                'read_at' => BrazilianDate::dateTime($recipient->read_at),
            ])->values(),
        ]);
    }

    public function attachment(int $announcement, int $attachment): StreamedResponse
    {
        $found = $this->announcements->findOrFail($announcement, $this->context->currentOrFail());

        return $this->announcements->attachmentResponse($this->announcements->attachment($found, $attachment));
    }

    public function destroy(int $announcement): RedirectResponse
    {
        $this->announcements->delete($this->announcements->findOrFail($announcement, $this->context->currentOrFail()));

        return redirect()
            ->route('panel.announcements.index')
            ->with('success', 'Comunicado removido. Ele some do sino de quem recebeu.');
    }

    protected function summary(Announcement $announcement): array
    {
        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'excerpt' => Str::limit($announcement->body, 120),
            'audience' => $announcement->audience->label(),
            'highlight' => $announcement->highlight,
            'published_at' => BrazilianDate::dateTime($announcement->published_at),
            'recipients' => (int) $announcement->recipients_count,
            'read' => (int) $announcement->read_count,
            'attachments_count' => (int) $announcement->attachments_count,
        ];
    }
}
