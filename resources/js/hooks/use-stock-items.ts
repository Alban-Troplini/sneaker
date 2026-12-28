import { useState } from 'react';
import { toPieces } from '@/lib/stock';
import type { StockProduct } from '@/types';

export type StockItem = {
    product: StockProduct;
    /** Solo le taglie toccate, per id della variante. */
    quantities: Record<number, string>;
    /** Scelto dall'elenco: il primo campo si attiva. Dopo una lettura no, perché si continua a leggere. */
    focus: boolean;
};

/**
 * Gli articoli scelti in un trasferimento, una rettifica, un inventario o una
 * stampa di etichette. `initial` è il numero da cui parte una taglia non ancora
 * toccata, `start` gli articoli che ci sono già all'apertura.
 */
export function useStockItems(
    initial?: (variantId: number) => string,
    start: StockItem[] = [],
) {
    const [items, setItems] = useState(start);

    const valueOf = (item: StockItem, variantId: number) =>
        item.quantities[variantId] ?? initial?.(variantId) ?? '';

    const add = (product: StockProduct) => {
        setItems((current) =>
            current.some((item) => item.product.id === product.id)
                ? current
                : [...current, { product, quantities: {}, focus: true }],
        );
    };

    /** Ogni lettura vale un pezzo in più. */
    const scan = (product: StockProduct, variantId: number) => {
        setItems((current) => {
            const known = current.find(
                (item) => item.product.id === product.id,
            );
            const item = known ?? { product, quantities: {}, focus: false };
            const next = {
                ...item,
                quantities: {
                    ...item.quantities,
                    [variantId]: String(toPieces(valueOf(item, variantId)) + 1),
                },
            };

            return known
                ? current.map((row) => (row === known ? next : row))
                : [...current, next];
        });
    };

    const change = (productId: number, variantId: number, qty: string) => {
        setItems((current) =>
            current.map((item) =>
                item.product.id === productId
                    ? {
                          ...item,
                          quantities: { ...item.quantities, [variantId]: qty },
                      }
                    : item,
            ),
        );
    };

    const remove = (productId: number) => {
        setItems((current) =>
            current.filter((item) => item.product.id !== productId),
        );
    };

    const quantities = items.flatMap((item) =>
        Object.entries(item.quantities).map(([id, qty]) => ({
            variant_id: Number(id),
            qty: qty.trim(),
        })),
    );

    return {
        items,
        valueOf,
        add,
        scan,
        change,
        remove,
        clear: () => setItems([]),
        /** Come le vuole il server. */
        quantities,
        pieces: quantities.reduce((sum, { qty }) => sum + toPieces(qty), 0),
    };
}
