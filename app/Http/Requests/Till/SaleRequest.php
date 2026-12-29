<?php

namespace App\Http\Requests\Till;

use App\Support\SalePayment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Qui si controlla solo la forma: i conti li fa SaleService, con i prezzi veri.
 */
class SaleRequest extends FormRequest
{
    /** Oltre 99.999,99 € è quasi certamente un errore di battitura. */
    public const MAX_CENTS = 9_999_999;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $cents = ['required', 'integer', 'min:0'];

        return [
            'client_uuid' => ['required', 'uuid'],
            'cart_id' => ['required', 'integer'],
            'total_cents' => $cents,
            'cash_cents' => $cents,
            'card_cents' => $cents,
            'cash_received_cents' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_CENTS],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cash_received_cents.*' => 'I contanti ricevuti vanno da zero a 99.999,99 €.',
        ];
    }

    public function payment(): SalePayment
    {
        return new SalePayment(
            $this->string('client_uuid')->lower()->toString(),
            $this->integer('cart_id'),
            $this->integer('total_cents'),
            $this->integer('cash_cents'),
            $this->integer('card_cents'),
            $this->filled('cash_received_cents') ? $this->integer('cash_received_cents') : null,
        );
    }
}
