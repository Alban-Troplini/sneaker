<?php

namespace Tests\Concerns;

use App\Models\Payment;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\RegisterSessionService;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Resi e cambi nei test, come li manda la pagina. Va usato insieme a UsesTill.
 */
trait MakesReturns
{
    /**
     * Un pezzo da rendere della vendita.
     *
     * @return array<string, mixed>
     */
    protected function piece(Sale $sale, Variant $variant, int $qty = 1, string $reason = 'taglia', string $condition = 'vendibile'): array
    {
        return [
            'sale_line_id' => $sale->lines()->where('variant_id', $variant->id)->sole()->id,
            'qty' => $qty,
            'reason' => $reason,
            'condition' => $condition,
        ];
    }

    /**
     * Il reso con gli importi giusti: contanti, se non si cambia altro.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int, int>  $items  pezzi nuovi per id della variante
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function draft(Sale $sale, array $lines, array $items = [], array $changes = []): array
    {
        $prices = $sale->lines()->pluck('unit_price_cents', 'id');
        $total = array_sum(array_map(fn (array $line) => $line['qty'] * $prices[$line['sale_line_id']], $lines));
        $new = 0;

        foreach ($items as $id => $qty) {
            $new += $qty * app(PricingService::class)->priceCents(Variant::query()->with('product')->findOrFail($id));
        }

        $card = $changes['card_cents'] ?? 0;
        $cash = abs($new - $total) - $card;

        return [
            'client_uuid' => (string) Str::uuid(),
            'sale_id' => $sale->id,
            'lines' => $lines,
            'total_cents' => $total,
            'items' => array_map(fn (int $id, int $qty) => ['variant_id' => $id, 'qty' => $qty], array_keys($items), $items),
            'items_total_cents' => $new,
            'cash_cents' => $cash,
            'card_cents' => $card,
            'cash_received_cents' => $new > $total && $cash > 0 ? $cash : null,
            ...$changes,
        ];
    }

    /** @param  array<string, mixed>  $draft */
    protected function send(Register $register, array $draft): TestResponse
    {
        return $this->postJson(route('returns.store', $register), $draft);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int, int>  $items
     * @param  array<string, mixed>  $changes
     */
    protected function giveBack(Register $register, Sale $sale, array $lines, array $items = [], array $changes = []): SaleReturn
    {
        return SaleReturn::query()->findOrFail($this->send($register, $this->draft($sale, $lines, $items, $changes))->assertOk()->json('id'));
    }

    protected function expectedCash(Register $register): int
    {
        $sessions = app(RegisterSessionService::class);

        return $sessions->expectedCents($sessions->current($register));
    }

    /**
     * I pagamenti sommano sempre al loro documento e le parti dei cambi si annullano.
     */
    protected function assertPaymentsMatch(): void
    {
        foreach (Sale::query()->with('payments')->get() as $sale) {
            $this->assertSame($sale->total_cents, (int) $sale->payments->sum('amount_cents'), $sale->code);
        }

        foreach (SaleReturn::query()->with(['payments', 'lines'])->get() as $return) {
            $this->assertSame(-$return->total_cents, (int) $return->payments->sum('amount_cents'), $return->code);
            $this->assertSame($return->total_cents, (int) $return->lines->sum(fn ($line) => $line->qty * $line->unit_price_cents));
        }

        $exchanged = Payment::query()->where('exchanged', true)->selectRaw('register_session_id, method, sum(amount_cents) as cents')->groupBy('register_session_id', 'method')->pluck('cents');
        $this->assertTrue($exchanged->every(fn ($cents) => (int) $cents === 0));
    }
}
