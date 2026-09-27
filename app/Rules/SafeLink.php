<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeLink implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;

        $relative = preg_match('#^/(?![/\\\\])[^\s]*$#', $value) === 1;
        $secure = str_starts_with(strtolower($value), 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false;

        if (! $relative && ! $secure) {
            $fail('O link precisa começar com / (uma tela do painel) ou com https://.');
        }
    }
}
