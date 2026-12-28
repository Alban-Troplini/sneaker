<?php

namespace Tests\Unit;

use App\Services\CostService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AverageCostTest extends TestCase
{
    #[DataProvider('arrivals')]
    public function test_weighted_average(int $stock, string $average, int $qty, int $cost, string $expected)
    {
        $this->assertSame($expected, CostService::average($stock, $average, $qty, $cost));
    }

    /**
     * @return array<string, array{int, string, int, int, string}>
     */
    public static function arrivals(): array
    {
        return [
            'primo carico' => [0, '0.0000', 10, 4000, '40.0000'],
            'secondo carico a costo diverso' => [10, '40.0000', 5, 5200, '44.0000'],
            'periodico, arrotondato per difetto' => [2, '10.0000', 1, 1100, '10.3333'],
            'periodico, arrotondato per eccesso' => [1, '10.0000', 2, 1100, '10.6667'],
            'metà esatta, per eccesso' => [1, '0.0001', 1, 1, '0.0051'],
            'giacenza a zero: vale il nuovo costo' => [0, '40.0000', 3, 5000, '50.0000'],
            'giacenza negativa: vale il nuovo costo' => [-2, '40.0000', 3, 5000, '50.0000'],
            'importi molto grandi' => [900_000, '99999.9900', 9999, 9_999_999, '99999.9900'],
        ];
    }
}
