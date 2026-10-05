<?php

namespace App\Services;

use App\Models\User;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DeployService
{
    public const DISK = 'local';

    public const REQUEST_FILE = 'deploy/request';

    public const STATUS_FILE = 'deploy/status.json';

    public const WINDOW_TIMEZONE = 'America/Manaus';

    public const WINDOW_HOUR = 23;

    public function request(User $user): void
    {
        Storage::disk(self::DISK)->put(self::REQUEST_FILE, str_replace(["\n", '|'], ' ', $user->name).'|'.now()->toIso8601String());

        Log::info('Deploy pedido pelo painel.', ['user_id' => $user->id]);
    }

    public function pendingRequest(): ?array
    {
        $disk = Storage::disk(self::DISK);

        if (! $disk->exists(self::REQUEST_FILE)) {
            return null;
        }

        [$name, $at] = array_pad(explode('|', trim((string) $disk->get(self::REQUEST_FILE)), 2), 2, null);

        return [
            'by' => $name,
            'at' => $at ? BrazilianDate::dateTime(CarbonImmutable::parse($at)) : null,
        ];
    }

    public function writeStatus(string $input, ?string $deployedAt = null): array
    {
        $deployed = null;
        $pending = [];

        foreach (preg_split('/\R/', trim($input)) ?: [] as $line) {
            [$kind, $sha, $subject] = array_pad(explode("\t", $line, 3), 3, '');

            if ($sha === '') {
                continue;
            }

            $entry = ['sha' => substr($sha, 0, 7), 'subject' => mb_substr($subject, 0, 200)];

            if ($kind === 'deployed') {
                $deployed = $entry;
            } elseif ($kind === 'pending' && count($pending) < 30) {
                $pending[] = $entry;
            }
        }

        $status = [
            'checked_at' => now()->toIso8601String(),
            'deployed' => $deployed,
            'deployed_at' => $deployedAt,
            'pending' => $pending,
        ];

        Storage::disk(self::DISK)->put(self::STATUS_FILE, json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $status;
    }

    public function status(): array
    {
        $disk = Storage::disk(self::DISK);
        $raw = $disk->exists(self::STATUS_FILE) ? json_decode((string) $disk->get(self::STATUS_FILE), true) : null;
        $raw = is_array($raw) ? $raw : [];
        $date = fn (?string $value) => $value ? BrazilianDate::dateTime(CarbonImmutable::parse($value)) : null;

        return [
            'known' => $raw !== [],
            'checked_at' => $date($raw['checked_at'] ?? null),
            'deployed' => $raw['deployed'] ?? null,
            'deployed_at' => $date($raw['deployed_at'] ?? null),
            'pending' => $raw['pending'] ?? [],
            'request' => $this->pendingRequest(),
            'window' => sprintf('%02d:00 no horário do Amazonas (%02d:00 em Brasília)', self::WINDOW_HOUR, (self::WINDOW_HOUR + 1) % 24),
        ];
    }
}
