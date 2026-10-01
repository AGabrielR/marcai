<?php

namespace App\Enums;

enum BillingCycle: int
{
    case Mensal = 1;
    case Anual = 2;

    public const ANNUAL_MONTHS_PAID = 10;

    public function label(): string
    {
        return match ($this) {
            self::Mensal => 'Mensal',
            self::Anual => 'Anual',
        };
    }

    public function monthsCovered(): int
    {
        return match ($this) {
            self::Mensal => 1,
            self::Anual => 12,
        };
    }

    public function monthsPaid(): int
    {
        return match ($this) {
            self::Mensal => 1,
            self::Anual => self::ANNUAL_MONTHS_PAID,
        };
    }

    public function monthlyFromPlan(float $planPrice): float
    {
        return round($planPrice * $this->monthsPaid() / $this->monthsCovered(), 2);
    }

    public function charge(float $monthly): float
    {
        return $this === self::Anual
            ? round($monthly * $this->monthsCovered())
            : round($monthly, 2);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label(), 'months_paid' => $case->monthsPaid(), 'months_covered' => $case->monthsCovered()],
            self::cases()
        );
    }
}
