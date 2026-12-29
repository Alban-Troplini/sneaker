<?php

namespace Tests\Unit;

use App\Support\DefectRate;
use App\Support\RatingScore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RatingFiguresTest extends TestCase
{
    #[DataProvider('averages')]
    public function test_the_average_is_rounded_once_to_the_nearest_tenth(int $total, int $votes, ?int $tenths)
    {
        $this->assertSame($tenths, (new RatingScore($total, $votes, 5))->tenths());
    }

    /** @return array<string, array{int, int, int|null}> */
    public static function averages(): array
    {
        return [
            'nessun voto non è zero' => [0, 0, null],
            'intera' => [8, 2, 40],
            '4,25 va in su' => [17, 4, 43],
            '3,75 va in su' => [15, 4, 38],
            '4,333 va in giù' => [13, 3, 43],
            '3,667 va in su' => [11, 3, 37],
            'minimo' => [1, 1, 10],
            'massimo' => [25, 5, 50],
        ];
    }

    #[DataProvider('rates')]
    public function test_the_defect_rate_has_one_decimal(int $sold, int $defective, ?int $tenths, bool $reliable)
    {
        $rate = new DefectRate($sold, $defective);

        $this->assertSame($tenths, $rate->tenths());
        $this->assertSame($reliable, $rate->isReliable());
    }

    /** @return array<string, array{int, int, int|null, bool}> */
    public static function rates(): array
    {
        return [
            'nessuna vendita non è zero' => [0, 0, null, false],
            '2 su 50' => [50, 2, 40, true],
            '1 su 30' => [30, 1, 33, true],
            '1 su 16' => [16, 1, 63, false],
            'pochi pezzi' => [19, 0, 0, false],
            'dalla soglia' => [20, 1, 50, true],
            'tutti' => [3, 3, 1000, false],
        ];
    }
}
