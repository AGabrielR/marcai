<?php

namespace App\Rules;

use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BrazilianPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = Phone::normalize((string) $value) ?? '';
        $length = strlen($digits);

        if ($length !== 10 && $length !== 11) {
            $fail('Informe um telefone com DDD, no formato (00) 00000-0000.');

            return;
        }

        if ((int) substr($digits, 0, 2) < 11) {
            $fail('Informe um DDD válido.');

            return;
        }

        if ($length === 11 && substr($digits, 2, 1) !== '9') {
            $fail('Celular com nove dígitos precisa começar com 9 depois do DDD.');
        }
    }
}
