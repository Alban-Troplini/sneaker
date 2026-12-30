import { t } from '@/lib/i18n';
import type { Cart, PaymentMethod, SaleSummary } from '@/types';

export const paymentNames: Record<PaymentMethod, string> = {
    contanti: t('Contanti'),
    carta: t('Carta'),
};

/** "Contanti", "Carta" oppure "Misto", come nella finestra di incasso. */
export function describePayments(methods: PaymentMethod[]): string {
    return methods.length > 1
        ? t('Misto')
        : methods.map((method) => paymentNames[method]).join('');
}

/** Come `describePayments`, dicendo anche se una parte è coperta da un reso. */
export function describeSale({
    payments,
    exchanged_cents: exchanged,
}: Pick<SaleSummary, 'payments' | 'exchanged_cents'>): string {
    return [
        ...(exchanged > 0 ? [t('Cambio')] : []),
        ...(payments.length > 0
            ? [describePayments(payments.map(({ method }) => method))]
            : []),
    ].join(' + ');
}

/** Gli importi tondi che un cliente dà di solito: 179,70 → 180 e 200. */
export function roundAmounts(cents: number): number[] {
    const rounded = [5_00, 10_00, 50_00].map(
        (note) => Math.ceil(cents / note) * note,
    );

    return [...new Set(rounded)].filter((amount) => amount > cents);
}

/** Cosa è cambiato tra il carrello mostrato e quello di adesso. */
export function cartChanges(before: Cart, after: Cart) {
    const old = new Map(before.lines.map((line) => [line.variant_id, line]));
    const prices = after.lines.flatMap((line) => {
        const was = old.get(line.variant_id);

        return was && was.price_cents !== line.price_cents
            ? [{ ...line, old_price_cents: was.price_cents }]
            : [];
    });
    const sameItems =
        before.lines.length === after.lines.length &&
        after.lines.every((line) => old.get(line.variant_id)?.qty === line.qty);

    return { prices, sameItems };
}

/**
 * Riconosce la richiesta di incasso, così ripeterla non vende due volte.
 * `crypto.randomUUID` esiste solo in HTTPS: qui basta la rete del negozio.
 */
export function createUuid(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = ((bytes[6] ?? 0) & 0x0f) | 0x40;
    bytes[8] = ((bytes[8] ?? 0) & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0'));

    return [
        hex.slice(0, 4),
        hex.slice(4, 6),
        hex.slice(6, 8),
        hex.slice(8, 10),
        hex.slice(10),
    ]
        .map((part) => part.join(''))
        .join('-');
}
