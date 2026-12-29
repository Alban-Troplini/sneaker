<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use Illuminate\Support\Collection;

/**
 * Quanto è stato incassato e quanto rimborsato in un'apertura di cassa, per
 * metodo. Conta solo il denaro vero: la parte di un cambio coperta dal reso sta
 * a parte, così fondo + vendite − rimborsi in contanti dà sempre gli attesi.
 */
class SessionTotals
{
    /**
     * @param  array<int, int>  $sessionIds
     * @return array<int, array{sales: array{contanti: int, carta: int}, refunds: array{contanti: int, carta: int}, exchanged_cents: int}> per id dell'apertura; i rimborsi come numeri positivi
     */
    public static function of(array $sessionIds): array
    {
        $rows = Payment::query()
            ->toBase()
            ->selectRaw('register_session_id, method, exchanged, return_id is not null as refund, sum(amount_cents) as cents')
            ->whereIn('register_session_id', $sessionIds)
            ->groupByRaw('register_session_id, method, exchanged, return_id is not null')
            ->get()
            ->groupBy('register_session_id');

        $totals = [];

        foreach ($sessionIds as $id) {
            $own = $rows->get($id, collect());
            $money = $own->where('exchanged', 0);
            $sum = fn (Collection $rows, PaymentMethod $method): int => (int) $rows->where('method', $method->value)->sum('cents');

            $totals[$id] = [
                'sales' => [
                    'contanti' => $sum($money->where('refund', 0), PaymentMethod::Cash),
                    'carta' => $sum($money->where('refund', 0), PaymentMethod::Card),
                ],
                'refunds' => [
                    'contanti' => -$sum($money->where('refund', 1), PaymentMethod::Cash),
                    'carta' => -$sum($money->where('refund', 1), PaymentMethod::Card),
                ],
                'exchanged_cents' => (int) $own->where('exchanged', 1)->where('refund', 0)->sum('cents'),
            ];
        }

        return $totals;
    }
}
