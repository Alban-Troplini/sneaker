<?php

namespace App\Services;

use App\Enums\CartStatus;
use App\Exceptions\CartRefused;
use App\Exceptions\RegisterUnavailable;
use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\User;
use App\Models\Variant;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unico punto che scrive carrelli e righe. Non muove e non prenota la merce.
 *
 * Ogni operazione blocca prima la riga della cassa: così due dispositivi sulla
 * stessa cassa si mettono in fila e il carrello attivo resta uno solo.
 */
class CartService
{
    public const MAX_QTY = 999;

    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    /**
     * Aggiunge un pezzo e dice quanti ce ne sono adesso nel carrello.
     */
    public function add(Register $register, Variant $variant, User $user): int
    {
        return $this->onRegister($register, function (Register $register, ?Cart $cart) use ($variant, $user): int {
            $this->requireSellable($variant);

            if ($cart === null) {
                $cart = (new Cart)->forceFill([
                    'register_id' => $register->id,
                    'user_id' => $user->id,
                    'status' => CartStatus::Active,
                ]);
                $cart->save();
            }

            $line = $cart->lines()->where('variant_id', $variant->id)->first()
                ?? (new CartLine)->forceFill(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'qty' => 0]);

            return $this->write($line, $line->qty + 1);
        });
    }

    /**
     * Toglie o aggiunge pezzi a una riga. Non scende sotto uno: per togliere la
     * riga c'è `remove`.
     */
    public function change(Register $register, Variant $variant, int $difference): void
    {
        $this->onLine($register, $variant, fn (CartLine $line) => max(1, $line->qty + $difference));
    }

    public function setQty(Register $register, Variant $variant, int $qty): void
    {
        $this->onLine($register, $variant, fn () => $qty);
    }

    /**
     * Con l'ultima riga se ne va anche il carrello.
     */
    public function remove(Register $register, Variant $variant): void
    {
        $this->onRegister($register, function (Register $register, ?Cart $cart) use ($variant): void {
            $cart?->lines()->where('variant_id', $variant->id)->delete();

            if ($cart?->lines()->doesntExist()) {
                $cart->delete();
            }
        });
    }

    public function clear(Register $register): void
    {
        $this->onRegister($register, function (Register $register, ?Cart $cart): void {
            $cart?->lines()->delete();
            $cart?->delete();
        });
    }

    public function suspend(Register $register, User $user): void
    {
        $this->onRegister($register, function (Register $register, ?Cart $cart) use ($user): void {
            if ($cart === null) {
                throw new CartRefused(__('Il carrello è vuoto: non c\'è niente da sospendere.'));
            }

            $this->park($cart, $user);
        });
    }

    /**
     * Porta su questa cassa un carrello sospeso, da qualunque cassa arrivi. Se
     * qui ce n'è già uno, va in sospeso al suo posto.
     */
    public function resume(Register $register, Cart $cart, User $user): void
    {
        $this->onRegister($register, function (Register $register, ?Cart $current) use ($cart, $user): void {
            // Con la riga bloccata, se due casse lo riprendono insieme la seconda lo trova già attivo.
            $suspended = Cart::query()->lockForUpdate()->find($cart->id);

            if ($suspended?->status !== CartStatus::Suspended) {
                throw new CartRefused(__('Questo carrello non è più in sospeso: l\'ha già ripreso qualcun altro.'));
            }

            if ($current !== null) {
                $this->park($current, $user);
            }

            $suspended->forceFill(['register_id' => $register->id, 'status' => CartStatus::Active])->save();
        });
    }

    /**
     * Salva i dati della cassa. Se viene disattivata, il suo carrello va in
     * sospeso, così si riprende da un'altra. Una cassa aperta va prima chiusa.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRegister(Register $register, array $data): void
    {
        DB::transaction(function () use ($register, $data): void {
            $current = Register::query()->lockForUpdate()->findOrFail($register->id);

            if (! ($data['active'] ?? true) && RegisterSession::query()->open()->where('register_id', $current->id)->exists()) {
                throw ValidationException::withMessages(['active' => __(':register è aperta: prima di disattivarla va chiusa con la conta dei contanti.', ['register' => $current->name])]);
            }

            $current->update($data);

            $cart = $current->active ? null : $this->activeCart($current);

            if ($cart !== null) {
                $this->park($cart, $cart->user);
            }
        }, self::ATTEMPTS);
    }

    /**
     * Elimina il carrello appena venduto. La cassa è già bloccata da SaleService.
     */
    public function discard(Cart $cart): void
    {
        $cart->lines()->delete();
        $cart->delete();
    }

    public function activeCart(Register $register): ?Cart
    {
        return Cart::query()
            ->where('register_id', $register->id)
            ->where('status', CartStatus::Active)
            ->first();
    }

    /**
     * @template Result
     *
     * @param  Closure(Register, Cart|null): Result  $work  riceve la cassa e il suo carrello attivo
     * @return Result
     */
    private function onRegister(Register $register, Closure $work): mixed
    {
        return DB::transaction(function () use ($register, $work): mixed {
            // Il blocco è la prima lettura: quelle dopo vedono già il lavoro di chi era in fila.
            $current = Register::query()->lockForUpdate()->findOrFail($register->id);

            if (! $current->active) {
                throw new RegisterUnavailable(__(':register è disattivata: scegli un\'altra cassa.', ['register' => $current->name]));
            }

            return $work($current, $this->activeCart($current));
        }, self::ATTEMPTS);
    }

    /**
     * @param  Closure(CartLine): int  $qty
     */
    private function onLine(Register $register, Variant $variant, Closure $qty): void
    {
        $this->onRegister($register, function (Register $register, ?Cart $cart) use ($variant, $qty): void {
            $line = $cart?->lines()->where('variant_id', $variant->id)->first();

            if ($line === null) {
                throw new CartRefused(__('Questo articolo non è più nel carrello.'));
            }

            $wanted = $qty($line);

            if ($wanted > $line->qty) {
                $this->requireSellable($variant);
            }

            $this->write($line, $wanted);
        });
    }

    private function write(CartLine $line, int $qty): int
    {
        if ($qty < 1 || $qty > self::MAX_QTY) {
            throw new CartRefused(__('Per ogni articolo i pezzi vanno da 1 a :max.', ['max' => self::MAX_QTY]));
        }

        $line->forceFill(['qty' => $qty])->save();

        return $qty;
    }

    private function requireSellable(Variant $variant): void
    {
        $current = Variant::query()->with(['product', 'size'])->findOrFail($variant->id);

        if (! $current->active || ! $current->product->active) {
            throw new CartRefused(__(':name :color :size è disattivato: non si può vendere.', ['name' => $current->product->name, 'color' => $current->color, 'size' => $current->size->value]));
        }
    }

    private function park(Cart $cart, User $user): void
    {
        $cart->forceFill([
            'status' => CartStatus::Suspended,
            'user_id' => $user->id,
            'suspended_at' => now(),
        ])->save();
    }
}
