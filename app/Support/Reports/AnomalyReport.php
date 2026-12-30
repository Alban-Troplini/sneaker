<?php

namespace App\Support\Reports;

use App\Models\RegisterSession;
use App\Models\SaleLine;
use Illuminate\Database\Eloquent\Builder;

/**
 * Le cose da controllare: solo da leggere. Una giacenza sbagliata si corregge
 * con una rettifica, una vendita e una chiusura non si toccano.
 */
class AnomalyReport
{
    /**
     * Righe vendute senza giacenza o con l'articolo disattivato, dalla più recente.
     *
     * @return Builder<SaleLine>
     */
    public function lines(DateRange $range): Builder
    {
        return $this->flagged($range)
            ->join('users', 'users.id', '=', 'sales.user_id')
            ->join('register_sessions', 'register_sessions.id', '=', 'sales.register_session_id')
            ->join('registers', 'registers.id', '=', 'register_sessions.register_id')
            ->with(['variant.size', 'variant.product.brand'])
            ->select(['sale_lines.*', 'sales.code as sale_code', 'sales.sold_at', 'users.name as seller', 'registers.name as register'])
            ->orderByDesc('sales.sold_at')
            ->orderByDesc('sale_lines.id');
    }

    /**
     * @return array{stock: int, inactive: int} righe; una può essere tutte e due le cose
     */
    public function counts(DateRange $range): array
    {
        $row = $this->flagged($range)
            ->toBase()
            ->selectRaw('sum(case when sale_lines.stock_anomaly then 1 else 0 end) as stock')
            ->selectRaw('sum(case when sale_lines.inactive then 1 else 0 end) as inactive')
            ->first();

        return ['stock' => (int) ($row->stock ?? 0), 'inactive' => (int) ($row->inactive ?? 0)];
    }

    /**
     * Chiusure in cui i contanti contati non sono quelli attesi. Contano nel
     * giorno della chiusura e non cambiano l'incasso.
     *
     * @return Builder<RegisterSession>
     */
    public function closings(DateRange $range): Builder
    {
        return RegisterSession::query()
            ->where('closed_at', '>=', $range->from)
            ->where('closed_at', '<', $range->to)
            ->whereColumn('counted_cents', '<>', 'expected_cents')
            ->orderByDesc('closed_at')
            ->orderByDesc('id');
    }

    /**
     * @return array{closings: int, missing_cents: int, extra_cents: int} mancanze ed eccedenze non si compensano
     */
    public function cashDifferences(DateRange $range): array
    {
        $differences = $this->closings($range)
            ->get(['id', 'counted_cents', 'expected_cents'])
            ->map(fn (RegisterSession $session) => (int) $session->counted_cents - (int) $session->expected_cents);

        return [
            'closings' => $differences->count(),
            'missing_cents' => (int) -$differences->filter(fn (int $cents) => $cents < 0)->sum(),
            'extra_cents' => (int) $differences->filter(fn (int $cents) => $cents > 0)->sum(),
        ];
    }

    /**
     * @return Builder<SaleLine>
     */
    private function flagged(DateRange $range): Builder
    {
        return SaleLine::query()
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->where('sales.sold_at', '>=', $range->from)
            ->where('sales.sold_at', '<', $range->to)
            ->where(fn (Builder $query) => $query->where('sale_lines.stock_anomaly', true)->orWhere('sale_lines.inactive', true));
    }
}
