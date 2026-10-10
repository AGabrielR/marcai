<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class FamilyNames
{
    public const PARTICLES = ['da', 'das', 'de', 'do', 'dos', 'e'];

    public const MAX_ALIASES = 20;

    public const SUGGESTION_PREFIX = 4;

    public static function normalize(?string $name): string
    {
        $ascii = Str::lower(Str::ascii((string) $name));
        $words = preg_split('/[^a-z]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_values(array_filter($words, fn (string $word) => ! in_array($word, self::PARTICLES, true))));
    }

    public static function words(?string $name): array
    {
        $normalized = self::normalize($name);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    public static function keys(Customer $member): array
    {
        return array_values(array_unique(array_filter([
            self::normalize($member->name),
            ...array_map(fn ($alias) => self::normalize($alias), (array) ($member->aliases ?? [])),
        ])));
    }

    public static function match(Collection $members, ?string $typed): array
    {
        $holder = $members->first(fn (Customer $member) => $member->guardian_id === null) ?? $members->first();
        $key = self::normalize($typed);

        if ($key === '') {
            return ['customer' => $holder, 'unsure' => false, 'learn' => false];
        }

        $known = $members->filter(fn (Customer $member) => in_array($key, self::keys($member), true));

        if ($known->count() === 1) {
            return ['customer' => $known->first(), 'unsure' => false, 'learn' => false];
        }

        if ($known->count() > 1) {
            return ['customer' => $holder, 'unsure' => true, 'learn' => false];
        }

        $words = explode(' ', $key);

        if (count($words) === 1) {
            $candidates = $members->filter(function (Customer $member) use ($words) {
                $first = self::words($member->name)[0] ?? '';

                return $first !== '' && (str_starts_with($first, $words[0]) || str_starts_with($words[0], $first)) && strlen($words[0]) >= 2;
            });

            return match ($candidates->count()) {
                0 => ['customer' => null, 'unsure' => false, 'learn' => false],
                1 => ['customer' => $candidates->first(), 'unsure' => false, 'learn' => true],
                default => ['customer' => $holder, 'unsure' => true, 'learn' => false],
            };
        }

        $sameStart = $members->filter(function (Customer $member) use ($words) {
            $theirs = self::words($member->name);

            return count($theirs) >= 2 && $theirs[0] === $words[0] && $theirs[1] === $words[1];
        });

        if ($sameStart->count() === 1) {
            return ['customer' => $sameStart->first(), 'unsure' => false, 'learn' => true];
        }

        if ($sameStart->count() > 1) {
            return ['customer' => $holder, 'unsure' => true, 'learn' => false];
        }

        $shortForm = $members->filter(function (Customer $member) use ($words) {
            $theirs = self::words($member->name);

            return count($theirs) === 1 && $theirs[0] === $words[0];
        });

        $sameFirst = $members->filter(fn (Customer $member) => (self::words($member->name)[0] ?? '') === $words[0]);

        if ($shortForm->count() === 1 && $sameFirst->count() === 1) {
            return ['customer' => $shortForm->first(), 'unsure' => true, 'learn' => false];
        }

        return ['customer' => null, 'unsure' => false, 'learn' => false];
    }

    public static function suggestion(Customer $member, Collection $family): ?Customer
    {
        $mine = self::words($member->name);

        if ($mine === []) {
            return null;
        }

        return $family
            ->reject(fn (Customer $other) => $other->id === $member->id)
            ->first(function (Customer $other) use ($mine) {
                $theirs = self::words($other->name);

                if ($theirs === []) {
                    return false;
                }

                if (in_array($mine[0], $theirs, true) || in_array($theirs[0], $mine, true)) {
                    return true;
                }

                $a = $mine[0];
                $b = $theirs[0] ?? '';
                $size = self::SUGGESTION_PREFIX;

                return strlen($a) >= $size && strlen($b) >= $size && substr($a, 0, $size) === substr($b, 0, $size);
            });
    }

    public static function withAlias(Customer $member, ?string $typed): array
    {
        $key = self::normalize($typed);
        $aliases = array_values(array_filter((array) ($member->aliases ?? [])));

        if ($key === '' || in_array($key, self::keys($member), true)) {
            return $aliases;
        }

        $aliases[] = $key;

        return array_slice($aliases, -self::MAX_ALIASES);
    }
}
