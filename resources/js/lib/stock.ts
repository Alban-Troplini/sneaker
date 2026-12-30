import { t, tn } from '@/lib/i18n';
import type { StockLocation, StockVariant } from '@/types';

export function stockAt(variant: StockVariant, locationId: number): number {
    return (
        variant.stock.find(({ location_id }) => location_id === locationId)
            ?.qty ?? 0
    );
}

/** "0 in negozio, 3 in magazzino"; i difettosi si nominano solo se ci sono. */
export function formatStock(
    variant: StockVariant,
    locations: StockLocation[],
): string {
    return locations
        .map((location) => ({
            ...location,
            qty: stockAt(variant, location.id),
        }))
        .filter(({ type, qty }) => type !== 'difettosi' || qty !== 0)
        .map(({ type, qty }) =>
            type === 'difettosi'
                ? tn(':count difettoso|:count difettosi', qty)
                : type === 'negozio'
                  ? t(':qty in negozio', { qty })
                  : t(':qty in magazzino', { qty }),
        )
        .join(', ');
}

/** I colori di un modello, ognuno con le sue taglie. */
export function byColor<Variant extends { color: string }>(product: {
    variants: Variant[];
}): { color: string; variants: Variant[] }[] {
    const colors = [...new Set(product.variants.map(({ color }) => color))];

    return colors.map((color) => ({
        color,
        variants: product.variants.filter((variant) => variant.color === color),
    }));
}

/** Con il segno anche quando è positivo: "+2", "−1", "0". */
export function formatDifference(pieces: number): string {
    return new Intl.NumberFormat('it-IT', { signDisplay: 'exceptZero' }).format(
        pieces,
    );
}

/** Un testo che non è un numero intero vale zero: l'errore arriva dal server. */
export function toPieces(text: string): number {
    return /^\d+$/.test(text.trim()) ? Number(text) : 0;
}
