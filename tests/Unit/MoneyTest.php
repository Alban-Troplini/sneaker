<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_amounts_are_read_in_cents(string $text, ?int $cents)
    {
        $this->assertSame($cents, Money::toCents($text));
    }

    /**
     * @return array<string, array{string, int|null}>
     */
    public static function amounts(): array
    {
        return [
            'virgola' => ['129,90', 12990],
            'punto' => ['129.90', 12990],
            'un decimale' => ['129,9', 12990],
            'intero' => [' 50 ', 5000],
            'migliaia' => ['1.299,90', 129990],
            'migliaia senza decimali' => ['1.299', 129900],
            'importo difficile in virgola mobile' => ['19,99', 1999],
            'tre decimali' => ['12,345', null],
            'negativo' => ['-5', null],
            'testo' => ['gratis', null],
            'vuoto' => ['', null],
        ];
    }
}
