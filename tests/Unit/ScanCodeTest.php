<?php

namespace Tests\Unit;

use App\Support\ScanCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScanCodeTest extends TestCase
{
    public function test_codes_have_a_letter_and_eight_digits()
    {
        $this->assertSame('V00001234', ScanCode::make(ScanCode::VARIANT, 1234));
        $this->assertSame('S00000451', ScanCode::make(ScanCode::SALE, 451));
    }

    #[DataProvider('texts')]
    public function test_read_or_typed_text_becomes_a_code(string $text, ?string $code)
    {
        $this->assertSame($code, ScanCode::normalize($text));
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function texts(): array
    {
        return [
            'dal lettore' => ["V00001234\r", 'V00001234'],
            'minuscolo' => ['v00001234', 'V00001234'],
            'solo il numero' => ['1234', 'V00001234'],
            'senza zeri' => ['V1234', 'V00001234'],
            'vendita' => ['S451', 'S00000451'],
            'altra lettera' => ['X00001234', null],
            'codice a barre EAN' => ['8001234567890', null],
            'indirizzo web' => ['https://esempio.it', null],
            'vuoto' => ['', null],
        ];
    }
}
