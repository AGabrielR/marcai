<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            'celular antigo com máscara ganha o nono dígito' => ['(67) 9999-0002', '67999990002'],
            'celular antigo só com dígitos ganha o nono dígito' => ['6799990002', '67999990002'],
            'celular que já tem o nono dígito não muda' => ['(67) 99999-0002', '67999990002'],
            'celular antigo começando com 6 ganha o nono dígito' => ['(11) 6123-4567', '11961234567'],
            'fixo começando com 3 não muda' => ['(11) 3333-1010', '1133331010'],
            'fixo começando com 2 não muda' => ['(21) 2555-1234', '2125551234'],
            'fixo começando com 5 não muda' => ['(51) 5555-1234', '5155551234'],
            'o 55 do país sai' => ['+55 (67) 99999-0001', '67999990001'],
            'o 55 do país sai e o nono dígito entra' => ['+55 67 9999-0002', '67999990002'],
            'DDD 55 não é confundido com o país' => ['(55) 99999-0001', '55999990001'],
            'vazio vira nulo' => ['', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalize(string $input, ?string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }

    public function test_normalizing_twice_gives_the_same_number(): void
    {
        $once = Phone::normalize('(67) 9999-0002');

        $this->assertSame($once, Phone::normalize($once));
    }

    public function test_format_shows_the_ninth_digit(): void
    {
        $this->assertSame('(67) 99999-0002', Phone::format('6799990002'));
        $this->assertSame('(11) 3333-1010', Phone::format('1133331010'));
    }
}
