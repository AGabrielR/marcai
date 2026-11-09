<?php

namespace App\Services;

use App\Enums\AnnouncementAudience;
use App\Enums\UserRole;
use App\Events\AnnouncementPublished;
use App\Models\Announcement;
use App\Models\AnnouncementAttachment;
use App\Models\AnnouncementRecipient;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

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
                'attachments',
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
                'attachments',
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

        $stored = [];

        try {
            $announcement = DB::transaction(function () use ($author, $tenant, $audience, $data, $recipients, &$stored) {
                $announcement = Announcement::create([
                    'tenant_id' => $tenant?->id,
                    'author_id' => $author->id,
                    'audience' => $audience,
                    'mode' => $tenant ? null : ($data['mode'] ?? null),
                    'title' => $data['title'],
                    'body' => $data['body'],
                    'link_url' => $data['link_url'] ?? null,
                    'link_label' => filled($data['link_url'] ?? null) ? ($data['link_label'] ?? null) : null,
                    'copy_text' => $data['copy_text'] ?? null,
                    'copy_label' => filled($data['copy_text'] ?? null) ? ($data['copy_label'] ?? null) : null,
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

                $this->storeAttachments($announcement, $data['attachments'] ?? [], $stored);

                return $announcement;
            });
        } catch (Throwable $e) {
            Storage::disk(AnnouncementAttachment::DISK)->delete($stored);

            throw $e;
        }

        $live = $recipients->filter(fn ($recipient) => $recipient->tenant_id !== null);

        if ($live->isNotEmpty()) {
            AnnouncementPublished::dispatch(
                $announcement,
                $live->map(fn ($recipient) => ['tenant_id' => $recipient->tenant_id, 'user_id' => $recipient->id])->values()->all(),
                $this->sender($announcement)
            );
        }

        return $announcement;
    }

    public function delete(Announcement $announcement): void
    {
        $announcement->delete();
    }

    public function attachment(Announcement $announcement, int $id): AnnouncementAttachment
    {
        return $announcement->attachments()->whereKey($id)->firstOrFail();
    }

    public function attachmentResponse(AnnouncementAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(AnnouncementAttachment::DISK);

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function formatAttachments(Announcement $announcement, string $prefix): array
    {
        return $announcement->attachments
            ->map(fn (AnnouncementAttachment $attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'url' => $prefix.'/'.$announcement->id.'/anexos/'.$attachment->id,
            ])
            ->values()
            ->all();
    }

    public function purgeOrphanFiles(): int
    {
        $disk = Storage::disk(AnnouncementAttachment::DISK);
        $ids = collect($disk->directories('announcements'))
            ->map(fn (string $directory) => basename($directory))
            ->filter(fn (string $id) => ctype_digit($id))
            ->map(fn (string $id) => (int) $id);

        if ($ids->isEmpty()) {
            return 0;
        }

        $existing = Announcement::withTrashed()->whereKey($ids->all())->pluck('id')->all();
        $orphans = $ids->diff($existing);

        foreach ($orphans as $id) {
            $disk->deleteDirectory($this->directory($id));
        }

        return $orphans->count();
    }

    protected function storeAttachments(Announcement $announcement, array $files, array &$stored): void
    {
        foreach (array_values($files) as $position => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = $file->store($this->directory($announcement->id), AnnouncementAttachment::DISK);
            $stored[] = $path;

            $announcement->attachments()->create([
                'path' => $path,
                'original_name' => Str::limit(basename((string) $file->getClientOriginalName()), 200, ''),
                'mime' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'position' => $position,
            ]);
        }
    }

    protected function directory(int $announcementId): string
    {
        return 'announcements/'.$announcementId;
    }

    public function recipientsFor(?Tenant $tenant, AnnouncementAudience $audience, array $data = []): Collection
    {
        if ($tenant === null && $audience === AnnouncementAudience::Vendedores) {
            return User::query()
                ->select(['users.id', 'users.tenant_id', 'users.name'])
                ->where('users.active', true)
                ->whereNull('users.tenant_id')
                ->where('users.role', UserRole::Vendedor->value)
                ->orderBy('users.id')
                ->get();
        }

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
                ->when($data['only_tenant_id'] ?? null, fn ($inner, $id) => $inner->where('users.tenant_id', (int) $id))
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
            ->with('user.tenant')
            ->orderByRaw('read_at is null')
            ->orderBy('read_at')
            ->get();
    }

    public function inbox(User $user, int $limit = self::INBOX_LIMIT): Collection
    {
        return $this->received($user)
            ->with(['tenant', 'attachments'])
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
        return $this->received($user)->with(['tenant', 'attachments'])->where('announcements.id', $id)->firstOrFail();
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
            ->with(['tenant', 'attachments'])
            ->where('announcements.highlight', true)
            ->whereNull('announcement_recipients.read_at')
            ->orderByDesc('announcements.published_at')
            ->first();
    }

    public function panelProps(User $user, mixed $requested = null, string $prefix = '/painel/avisos'): array
    {
        $open = null;

        if (is_numeric($requested)) {
            $open = $this->received($user)->with(['tenant', 'attachments'])->where('announcements.id', (int) $requested)->first();
        }

        return [
            'unread' => $this->unreadCount($user),
            'items' => $this->inbox($user)->map(fn (Announcement $announcement) => $this->formatForRecipient($announcement, $prefix))->values(),
            'open' => $open ? $this->formatForRecipient($open, $prefix) : null,
            'highlight' => $open ? null : $this->highlightFor($user)?->id,
        ];
    }

    public function formatForRecipient(Announcement $announcement, string $prefix = '/painel/avisos'): array
    {
        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'body' => $announcement->body,
            'link_url' => $announcement->link_url,
            'link_label' => $announcement->link_label,
            'copy_text' => $announcement->copy_text,
            'copy_label' => $announcement->copy_label,
            'highlight' => $announcement->highlight,
            'sender' => $this->sender($announcement),
            'published_at' => $announcement->published_at?->toIso8601String(),
            'published_label' => BrazilianDate::dateTime($announcement->published_at),
            'read' => $announcement->getAttribute('read_at') !== null,
            'attachments' => $this->formatAttachments($announcement, $prefix),
            'read_url' => $prefix.'/'.$announcement->id.'/lido',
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
