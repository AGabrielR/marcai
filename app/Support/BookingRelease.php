<?php

namespace App\Support;

use App\Enums\BookingWindow;
use App\Models\Tenant;
use Carbon\CarbonImmutable;

final class BookingRelease
{
    public const MONTHS = [
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril', 5 => 'maio', 6 => 'junho',
        7 => 'julho', 8 => 'agosto', 9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    ];

    private function __construct(
        public readonly string $today,
        public readonly string $lastOpen,
        public readonly string $showUntil,
        public readonly ?string $notice = null,
        public readonly ?CarbonImmutable $closedMonth = null,
        public readonly bool $waitingOwner = false,
    ) {}

    public static function for(Tenant $tenant, ?CarbonImmutable $now = null): self
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tenant->timezone ?: config('app.timezone'));
        $today = $now->startOfDay();

        if (($tenant->booking_window ?? BookingWindow::Movel) !== BookingWindow::Mensal) {
            $last = $today->addDays(max(1, (int) $tenant->max_advance_days) - 1)->toDateString();

            return new self($today->toDateString(), $last, $last);
        }

        $next = $today->startOfMonth()->addMonthNoOverflow();
        $releaseAt = self::releaseAt($tenant, $today->startOfMonth());
        $confirmation = (bool) $tenant->release_confirmation;
        $released = $tenant->released_month?->toDateString();
        $opened = ($released !== null && $released >= $next->toDateString()) || (! $confirmation && $now->greaterThanOrEqualTo($releaseAt));

        $closed = $opened ? $next->addMonthNoOverflow() : $next;
        $closedReleaseAt = $opened ? self::releaseAt($tenant, $next) : $releaseAt;
        $name = self::MONTHS[$closed->month];
        $shown = $closedReleaseAt->setTimezone(DisplayTimezone::current());

        return new self(
            $today->toDateString(),
            $closed->subDay()->toDateString(),
            $closed->endOfMonth()->toDateString(),
            $confirmation
                ? "Agenda de {$name} ainda fechada"
                : "Agenda de {$name} abre dia {$shown->format('d/m')} às {$shown->format('H:i')}",
            $closed,
            $confirmation && ! $opened && $now->greaterThanOrEqualTo($releaseAt),
        );
    }

    public static function releaseAt(Tenant $tenant, CarbonImmutable $month): CarbonImmutable
    {
        $day = min(28, max(1, (int) ($tenant->release_day ?: 20)));

        return $month->startOfMonth()->setDay($day)->setTimeFromTimeString(substr((string) ($tenant->release_time ?: '09:00'), 0, 5));
    }

    public function allows(string $date): bool
    {
        return $date <= $this->lastOpen;
    }

    public function closedMonthName(): ?string
    {
        return $this->closedMonth ? self::MONTHS[$this->closedMonth->month] : null;
    }
}
