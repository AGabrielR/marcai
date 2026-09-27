<?php

namespace App\Services;

use App\Enums\AnnouncementAudience;
use App\Enums\UserRole;
use App\Events\AnnouncementPublished;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnnouncementService
{
    public const PLATFORM_SENDER = 'Marcaí';

    public const INBOX_LIMIT = 30;

    public function getAll(?Tenant $tenant = null): Collection
    {
        return $this->sent($tenant)
            ->with('author')
            ->withCount([
                'recipients',
                'recipients as read_count' => fn ($query) => $query->whereNotNull('read_at'),
            ])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();
    }

    public function findOrFail(int $id, ?Tenant $tenant = null): Announcement
    {
        return $this->sent($tenant)
            ->withCount([
                'recipients',
                'recipients as read_count' => fn ($query) => $query->whereNotNull('read_at'),
            ])
            ->findOrFail($id);
    }

    public function create(array $data): Announcement
    {
        return $this->publish($data['author'], $data['tenant'] ?? null, $data);
    }

    public function publish(User $author, ?Tenant $tenant, array $data): Announcement
    {
        $audience = AnnouncementAudience::from((int) $data['audience']);
        $recipients = $this->recipientsFor($tenant, $audience, $data);

        $announcement = DB::transaction(function () use ($author, $tenant, $audience, $data, $recipients) {
            $announcement = Announcement::create([
                'tenant_id' => $tenant?->id,
                'author_id' => $author->id,
                'audience' => $audience,
                'mode' => $tenant ? null : ($data['mode'] ?? null),
                'title' => $data['title'],
                'body' => $data['body'],
                'link_url' => $data['link_url'] ?? null,
                'link_label' => filled($data['link_url'] ?? null) ? ($data['link_label'] ?? null) : null,
                'highlight' => (bool) ($data['highlight'] ?? false),
                'published_at' => now(),
            ]);

            $now = now();

            foreach ($recipients->chunk(500) as $chunk) {
                AnnouncementRecipient::insert($chunk->map(fn ($recipient) => [
                    'announcement_id' => $announcement->id,
                    'user_id' => $recipient->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            }

            return $announcement;
        });

        if ($recipients->isNotEmpty()) {
            AnnouncementPublished::dispatch(
                $announcement,
                $recipients->map(fn ($recipient) => ['tenant_id' => $recipient->tenant_id, 'user_id' => $recipient->id])->values()->all(),
                $this->sender($announcement)
            );
        }

        return $announcement;
    }

    public function delete(Announcement $announcement): void
    {
        $announcement->delete();
    }

    public function recipientsFor(?Tenant $tenant, AnnouncementAudience $audience, array $data = []): Collection
    {
        $query = User::query()
            ->select(['users.id', 'users.tenant_id', 'users.name'])
            ->where('users.active', true)
            ->whereNotNull('users.tenant_id');

        if ($tenant === null) {
            $roles = $audience === AnnouncementAudience::DonosEEquipe
                ? [UserRole::Cliente->value, UserRole::Funcionario->value]
                : [UserRole::Cliente->value];

            return $query
                ->whereIn('users.role', $roles)
                ->join('tenants', 'tenants.id', '=', 'users.tenant_id')
                ->where('tenants.active', true)
                ->whereNull('tenants.deleted_at')
                ->when($data['mode'] ?? null, fn ($inner, $mode) => $inner->where('tenants.mode', (int) $mode))
                ->orderBy('users.id')
                ->get();
        }

        return $query
            ->where('users.tenant_id', $tenant->id)
            ->where('users.role', UserRole::Funcionario->value)
            ->when($audience === AnnouncementAudience::Escolhidos, fn ($inner) => $inner->whereIn('users.id', $data['user_ids'] ?? []))
            ->orderBy('users.id')
            ->get();
    }

    public function readers(Announcement $announcement): Collection
    {
        return $announcement->recipients()
            ->with('user')
            ->orderByRaw('read_at is null')
            ->orderBy('read_at')
            ->get();
    }

    public function inbox(User $user, int $limit = self::INBOX_LIMIT): Collection
    {
        return $this->received($user)
            ->with('tenant')
            ->orderByDesc('announcements.published_at')
            ->orderByDesc('announcements.id')
            ->limit($limit)
            ->get();
    }

    public function unreadCount(User $user): int
    {
        return $this->received($user)->whereNull('announcement_recipients.read_at')->count();
    }

    public function findForRecipient(User $user, int $id): Announcement
    {
        return $this->received($user)->with('tenant')->where('announcements.id', $id)->firstOrFail();
    }

    public function markRead(User $user, int $id): Announcement
    {
        $announcement = $this->findForRecipient($user, $id);

        AnnouncementRecipient::query()
            ->where('announcement_id', $announcement->id)
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $announcement;
    }

    public function highlightFor(User $user): ?Announcement
    {
        return $this->received($user)
            ->with('tenant')
            ->where('announcements.highlight', true)
            ->whereNull('announcement_recipients.read_at')
            ->orderByDesc('announcements.published_at')
            ->first();
    }

    public function panelProps(User $user, mixed $requested = null): array
    {
        $open = null;

        if (is_numeric($requested)) {
            $open = $this->received($user)->with('tenant')->where('announcements.id', (int) $requested)->first();
        }

        return [
            'unread' => $this->unreadCount($user),
            'items' => $this->inbox($user)->map(fn (Announcement $announcement) => $this->formatForRecipient($announcement))->values(),
            'open' => $open ? $this->formatForRecipient($open) : null,
            'highlight' => $open ? null : $this->highlightFor($user)?->id,
        ];
    }

    public function formatForRecipient(Announcement $announcement): array
    {
        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'body' => $announcement->body,
            'link_url' => $announcement->link_url,
            'link_label' => $announcement->link_label,
            'highlight' => $announcement->highlight,
            'sender' => $this->sender($announcement),
            'published_at' => $announcement->published_at?->toIso8601String(),
            'published_label' => BrazilianDate::dateTime($announcement->published_at),
            'read' => $announcement->getAttribute('read_at') !== null,
        ];
    }

    public function sender(Announcement $announcement): string
    {
        return $announcement->isPlatform()
            ? self::PLATFORM_SENDER
            : ($announcement->tenant?->name ?? 'Seu negócio');
    }

    protected function sent(?Tenant $tenant): Builder
    {
        return $tenant === null
            ? Announcement::query()->platform()
            : Announcement::query()->ofTenant($tenant->id);
    }

    protected function received(User $user): Builder
    {
        return Announcement::query()
            ->join('announcement_recipients', 'announcement_recipients.announcement_id', '=', 'announcements.id')
            ->where('announcement_recipients.user_id', $user->id)
            ->whereNull('announcement_recipients.deleted_at')
            ->select('announcements.*', 'announcement_recipients.read_at as read_at');
    }
}
