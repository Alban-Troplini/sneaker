<?php

namespace App\Support;

use App\Models\Promotion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * I prezzi scontati di un articolo da adesso in poi, uno dopo l'altro. In ogni
 * momento c'è una promozione sola, la più conveniente: gli sconti non si sommano.
 */
class PromotionTimeline
{
    /**
     * @param  list<Promotion>  $promotions  quelle attive che valgono per l'articolo
     * @return list<array{promotion_id: int, price_cents: int, from: CarbonImmutable, to: CarbonImmutable}>
     */
    public static function of(int $listCents, array $promotions, CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now)->startOfSecond();
        $moments = [];

        foreach ($promotions as $promotion) {
            if ($promotion->ends_at->gt($now)) {
                $start = $promotion->starts_at->max($now);
                $moments[$start->getTimestamp()] = $start;
                $moments[$promotion->ends_at->getTimestamp()] = $promotion->ends_at;
            }
        }

        ksort($moments);
        $moments = array_values($moments);
        $timeline = [];

        foreach ($moments as $index => $from) {
            $best = self::best($listCents, $promotions, $from);
            $to = $moments[$index + 1] ?? null;

            if ($best === null || $to === null) {
                continue;
            }

            $last = array_key_last($timeline);

            // Una promozione che non incide a metà di un'altra non la divide in due.
            if ($last !== null && $timeline[$last]['promotion_id'] === $best->id && $timeline[$last]['to']->eq($from)) {
                $timeline[$last]['to'] = $to;

                continue;
            }

            $timeline[] = ['promotion_id' => $best->id, 'price_cents' => $best->discounted($listCents), 'from' => $from, 'to' => $to];
        }

        return $timeline;
    }

    /**
     * La più conveniente in un certo momento; a pari prezzo la più vecchia.
     * Null se nessuna abbassa il prezzo.
     *
     * @param  list<Promotion>  $promotions
     */
    private static function best(int $listCents, array $promotions, CarbonInterface $moment): ?Promotion
    {
        $best = null;

        foreach ($promotions as $promotion) {
            if ($promotion->starts_at->gt($moment) || $promotion->ends_at->lte($moment)) {
                continue;
            }

            $cents = $promotion->discounted($listCents);

            if ($cents < ($best?->discounted($listCents) ?? $listCents)
                || ($best !== null && $cents === $best->discounted($listCents) && $promotion->id < $best->id)) {
                $best = $promotion;
            }
        }

        return $best;
    }
}
