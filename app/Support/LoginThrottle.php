<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginThrottle
{
    public const MAX_PER_LOGIN = 5;

    public const MAX_PER_IP = 20;

    public const MAX_LOCK_SECONDS = 3600;

    public const EVENTS_KEY = 'security:login-lockouts';

    protected function loginKey(string $login, string $ip): string
    {
        return 'login:'.sha1(mb_strtolower($login)).'|'.$ip;
    }

    protected function ipKey(string $ip): string
    {
        return 'login-ip:'.$ip;
    }

    protected function lockKey(string $login, string $ip): string
    {
        return 'login-locked:'.sha1(mb_strtolower($login)).'|'.$ip;
    }

    protected function countKey(string $login): string
    {
        return 'login-lockouts:'.sha1(mb_strtolower($login));
    }

    public function ensureAllowed(string $login, string $ip): void
    {
        $until = Cache::get($this->lockKey($login, $ip));

        if ($until && $until > now()->timestamp) {
            $this->refuse($until - now()->timestamp);
        }

        if (RateLimiter::tooManyAttempts($this->ipKey($ip), self::MAX_PER_IP)) {
            $this->refuse(RateLimiter::availableIn($this->ipKey($ip)));
        }
    }

    public function failed(string $login, string $ip): bool
    {
        RateLimiter::hit($this->ipKey($ip), 600);
        RateLimiter::hit($this->loginKey($login, $ip), 60);

        if (! RateLimiter::tooManyAttempts($this->loginKey($login, $ip), self::MAX_PER_LOGIN)) {
            return false;
        }

        RateLimiter::clear($this->loginKey($login, $ip));

        $count = Cache::increment($this->countKey($login));
        Cache::put($this->countKey($login), $count, now()->addDay());

        $seconds = min(60 * (2 ** ($count - 1)), self::MAX_LOCK_SECONDS);
        Cache::put($this->lockKey($login, $ip), now()->timestamp + $seconds, $seconds);

        $events = Cache::get(self::EVENTS_KEY, []);
        $events[] = ['login' => self::mask($login), 'ip' => $ip, 'count' => $count, 'minutes' => (int) ceil($seconds / 60), 'at' => now()->toIso8601String()];
        Cache::put(self::EVENTS_KEY, array_slice($events, -50), now()->addDays(2));

        return true;
    }

    public function succeeded(string $login, string $ip): void
    {
        RateLimiter::clear($this->loginKey($login, $ip));
        Cache::forget($this->lockKey($login, $ip));
        Cache::forget($this->countKey($login));
    }

    protected function refuse(int $seconds): void
    {
        $wait = $seconds >= 90 ? ceil($seconds / 60).' minutos' : max(1, $seconds).' segundos';

        throw ValidationException::withMessages([
            'login' => "Muitas tentativas. Tente de novo em {$wait}.",
        ]);
    }

    public static function mask(string $login): string
    {
        if (str_contains($login, '@')) {
            [$name, $domain] = explode('@', $login, 2);

            return mb_substr($name, 0, 2).'***@'.$domain;
        }

        $digits = preg_replace('/\D/', '', $login);

        return '***'.substr($digits, -4);
    }
}
