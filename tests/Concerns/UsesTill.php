<?php

namespace Tests\Concerns;

use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use App\Services\RegisterSessionService;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Una cassa nei test: aprire, riempire il carrello e incassare come fa la pagina.
 */
trait UsesTill
{
    protected function openTill(Register $register, User $user, int $openingCents = 10000): RegisterSession
    {
        return app(RegisterSessionService::class)->open($register, $openingCents, $user);
    }

    protected function fill(Register $register, Variant $variant, int $qty = 1): void
    {
        $this->postJson(route('till.cart.add', [$register, $variant]))->assertOk();
        $this->putJson(route('till.cart.update', [$register, $variant]), ['qty' => $qty])->assertOk();
    }

    /**
     * Il pagamento del carrello che c'è adesso: contanti esatti, se non si cambia altro.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function payment(Register $register, array $changes = []): array
    {
        $cart = $this->getJson(route('till.cart.show', $register))->json('state.cart');
        $card = $changes['card_cents'] ?? 0;
        $cash = $cart['total_cents'] - $card;

        return [
            'client_uuid' => (string) Str::uuid(),
            'cart_id' => $cart['id'],
            'total_cents' => $cart['total_cents'],
            'cash_cents' => $cash,
            'card_cents' => $card,
            'cash_received_cents' => $cash > 0 ? $cash : null,
            ...$changes,
        ];
    }

    /** @param  array<string, mixed>  $payment */
    protected function sell(Register $register, array $payment): TestResponse
    {
        return $this->postJson(route('till.sell', $register), $payment);
    }

    /** @param  array<string, mixed>  $changes */
    protected function sellCart(Register $register, array $changes = []): Sale
    {
        $id = $this->sell($register, $this->payment($register, $changes))->assertOk()->json('sale.id');

        return Sale::query()->findOrFail($id);
    }
}
