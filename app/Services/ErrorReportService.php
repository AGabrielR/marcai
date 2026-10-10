<?php

namespace App\Services;

use App\Enums\ErrorSource;
use App\Models\ErrorReport;
use App\Support\BrazilianDate;
use App\Support\ErrorScrubber;
use App\Support\TenantContext;
use App\Support\UserAgent;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ErrorReportService
{
    use DetectsLostConnections;

    public const RETENTION_DAYS = 30;

    public const MAX_MESSAGE = 2000;

    public const MAX_TRACE = 30000;

    protected static bool $recording = false;

    public function getAll(): Collection
    {
        return ErrorReport::query()->orderByDesc('last_seen_at')->get();
    }

    public function findOrFail(int $id): ErrorReport
    {
        return ErrorReport::query()->findOrFail($id);
    }

    public function create(array $data): ErrorReport
    {
        $now = now();
        $fingerprint = sha1(implode('|', [
            $data['source']->value,
            $data['exception_class'],
            $data['file'] ?? '',
            $data['line'] ?? '',
            ($data['file'] ?? null) === null ? $data['message'] : '',
        ]));

        $attributes = [
            'message' => Str::limit($data['message'], self::MAX_MESSAGE, ''),
            'trace' => isset($data['trace']) ? Str::limit($data['trace'], self::MAX_TRACE, '') : null,
            'method' => $data['method'] ?? null,
            'url' => isset($data['url']) ? Str::limit($data['url'], 2000, '') : null,
            'tenant_slug' => $data['tenant_slug'] ?? null,
            'user_id' => $data['user_id'] ?? null,
            'user_role' => $data['user_role'] ?? null,
            'device' => $data['device'] ?? null,
            'user_agent' => isset($data['user_agent']) ? Str::limit($data['user_agent'], 500, '') : null,
            'viewport' => $data['viewport'] ?? null,
            'translated' => $data['translated'] ?? null,
        ];

        $existing = ErrorReport::query()->where('fingerprint', $fingerprint)->first();

        if ($existing) {
            return $this->update($existing, $attributes + ['last_seen_at' => $now]);
        }

        try {
            return ErrorReport::query()->create($attributes + [
                'fingerprint' => $fingerprint,
                'source' => $data['source'],
                'exception_class' => Str::limit($data['exception_class'], 250, ''),
                'file' => isset($data['file']) ? Str::limit($data['file'], 500, '') : null,
                'line' => $data['line'] ?? null,
                'occurrences' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->update(
                ErrorReport::query()->where('fingerprint', $fingerprint)->firstOrFail(),
                $attributes + ['last_seen_at' => $now]
            );
        }
    }

    public function update(Model $report, array $data): ErrorReport
    {
        $changes = $data + ['occurrences' => DB::raw('occurrences + 1')];

        if ($report->resolved_at !== null) {
            $changes += ['resolved_at' => null, 'reopened_at' => $data['last_seen_at'] ?? now(), 'notified_at' => null];
        }

        ErrorReport::query()->whereKey($report->getKey())->update($changes);

        return $report->refresh();
    }

    public function delete(Model $report): void
    {
        $report->delete();
    }

    public function recordException(Throwable $e): ?ErrorReport
    {
        if (self::$recording || $this->causedByLostConnection($e)) {
            return null;
        }

        self::$recording = true;

        try {
            $location = ErrorScrubber::location($e);

            return $this->create($this->context() + [
                'source' => ErrorSource::Servidor,
                'exception_class' => get_class($e),
                'file' => $location['file'],
                'line' => $location['line'],
                'message' => ErrorScrubber::mask($e->getMessage()) ?: '(sem mensagem)',
                'trace' => ErrorScrubber::trace($e),
            ]);
        } catch (Throwable) {
            return null;
        } finally {
            self::$recording = false;
        }
    }

    public function recordBrowser(array $data): ?ErrorReport
    {
        if (self::$recording) {
            return null;
        }

        self::$recording = true;

        try {
            $context = $this->context();

            return $this->create([
                'source' => ErrorSource::Navegador,
                'exception_class' => $data['name'] ?? 'Error',
                'file' => ErrorScrubber::withoutQuery($data['file'] ?? null),
                'line' => $data['line'] ?? null,
                'message' => ErrorScrubber::mask($data['message']) ?: '(sem mensagem)',
                'trace' => isset($data['stack']) ? ErrorScrubber::mask($data['stack']) : null,
                'method' => null,
                'url' => ErrorScrubber::withoutQuery($data['url'] ?? null),
                'tenant_slug' => $context['tenant_slug'],
                'user_id' => $context['user_id'],
                'user_role' => $context['user_role'],
                'device' => $context['device'],
                'user_agent' => $context['user_agent'],
                'viewport' => $data['viewport'] ?? null,
                'translated' => isset($data['translated']) ? (bool) $data['translated'] : null,
            ]);
        } catch (Throwable) {
            return null;
        } finally {
            self::$recording = false;
        }
    }

    public function groups(int $hours): array
    {
        return ErrorReport::query()
            ->where('last_seen_at', '>=', now()->subHours($hours))
            ->orderByDesc('last_seen_at')
            ->limit(200)
            ->get()
            ->map(fn (ErrorReport $report) => $this->format($report))
            ->all();
    }

    public function resolve(ErrorReport $report): ErrorReport
    {
        $report->forceFill(['resolved_at' => now()])->save();

        return $report;
    }

    public function pendingNotifications(): Collection
    {
        return ErrorReport::query()->open()->whereNull('notified_at')->orderByDesc('last_seen_at')->get();
    }

    public function markNotified(Collection $reports): void
    {
        if ($reports->isEmpty()) {
            return;
        }

        ErrorReport::query()->whereKey($reports->modelKeys())->update(['notified_at' => now()]);
    }

    public function prune(int $days = self::RETENTION_DAYS): int
    {
        $cutoff = now()->subDays($days);

        return ErrorReport::query()
            ->where(fn ($query) => $query
                ->where('last_seen_at', '<', $cutoff)
                ->orWhere('resolved_at', '<', $cutoff))
            ->delete();
    }

    public function failedJobs(int $limit = 20): array
    {
        return DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->limit($limit)
            ->get(['id', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn ($job) => [
                'id' => $job->id,
                'name' => $this->jobName($job->payload),
                'queue' => $job->queue,
                'error' => ErrorScrubber::mask(Str::before((string) $job->exception, "\n")),
                'failed_at' => BrazilianDate::dateTime(Carbon::parse($job->failed_at)),
            ])
            ->all();
    }

    public function failedJobsCount(): int
    {
        return DB::table('failed_jobs')->count();
    }

    public function format(ErrorReport $report, bool $withTrace = false): array
    {
        return [
            'id' => $report->id,
            'source' => $report->source->value,
            'source_label' => $report->source->label(),
            'exception_class' => $report->exception_class,
            'location' => $report->file ? $report->file.($report->line ? ':'.$report->line : '') : null,
            'message' => $report->message,
            'method' => $report->method,
            'url' => $report->url,
            'tenant_slug' => $report->tenant_slug,
            'user_id' => $report->user_id,
            'user_role' => $report->user_role?->label(),
            'device' => $report->device,
            'user_agent' => $withTrace ? $report->user_agent : null,
            'viewport' => $report->viewport,
            'translated' => $report->translated,
            'translated_label' => $report->translated === null ? null : ($report->translated ? 'Sim, pela tradução automática do navegador' : 'Não'),
            'occurrences' => $report->occurrences,
            'first_seen_at' => BrazilianDate::dateTime($report->first_seen_at),
            'last_seen_at' => BrazilianDate::dateTime($report->last_seen_at),
            'resolved_at' => BrazilianDate::dateTime($report->resolved_at),
            'reopened_at' => BrazilianDate::dateTime($report->reopened_at),
            'trace' => $withTrace ? $report->trace : null,
        ];
    }

    protected function context(): array
    {
        $context = ['tenant_slug' => null, 'user_id' => null, 'user_role' => null, 'url' => null, 'method' => null, 'device' => null, 'user_agent' => null];

        try {
            $context['tenant_slug'] = app(TenantContext::class)->current()?->slug;
        } catch (Throwable) {
        }

        try {
            $user = Auth::user();
            $context['user_id'] = $user?->id;
            $context['user_role'] = $user?->role;
        } catch (Throwable) {
        }

        try {
            $agent = request()->userAgent();

            if (filled($agent)) {
                $context['user_agent'] = $agent;
                $context['device'] = UserAgent::describe($agent);
            }
        } catch (Throwable) {
        }

        try {
            $request = request();

            if ($request->route() !== null) {
                $context['url'] = ErrorScrubber::withoutQuery($request->url());
                $context['method'] = $request->method();
            }
        } catch (Throwable) {
        }

        return $context;
    }

    protected function jobName(?string $payload): string
    {
        $decoded = json_decode((string) $payload, true);

        return is_array($decoded) && isset($decoded['displayName'])
            ? class_basename((string) $decoded['displayName'])
            : 'Job';
    }
}
