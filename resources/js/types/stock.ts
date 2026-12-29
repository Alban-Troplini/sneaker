import type { LowestPrice, PriceQuote } from './promotions';

export type StockLocation = {
    id: number;
    name: string;
    type: 'negozio' | 'magazzino' | 'difettosi';
};

/** `stock` contiene solo le sedi in cui la merce è passata: le altre valgono zero. */
export type StockVariant = PriceQuote & {
    id: number;
    code: string;
    color: string;
    size: string;
    active: boolean;
    lowest: LowestPrice | null;
    stock: { location_id: number; qty: number }[];
};

/** Un modello con prezzo e pezzi per taglia e sede: lo vedono tutti, quindi niente costi. */
export type StockProduct = PriceQuote & {
    id: number;
    name: string;
    brand: string;
    lowest: LowestPrice | null;
    active: boolean;
    photo_url: string | null;
    variants: StockVariant[];
};

/** Come si chiama una variante in un elenco. */
export type VariantLabel = {
    name: string;
    brand: string;
    color: string;
    size: string;
};

export type TransferSummary = {
    id: number;
    from: string;
    to: string;
    user: string;
    created_at: string;
};

export type TransferListItem = TransferSummary & { pieces: number };

export type TransferRow = VariantLabel & { id: number; qty: number };

/** `qty` ha il segno: negativa se i pezzi sono stati tolti. */
export type Adjustment = VariantLabel & {
    id: number;
    location: string;
    qty: number;
    motive: string;
    user: string;
    created_at: string;
};

export type StockCountSummary = {
    id: number;
    location_id: number;
    location: string;
    user: string;
    confirmed: boolean;
    created_at: string;
    closed_at: string | null;
};

export type StockCountListItem = StockCountSummary & { counted: number };

/**
 * `expected` è la giacenza nel momento della conta, `current` quella di adesso,
 * vuota se l'inventario è confermato.
 */
export type StockCountLine = VariantLabel & {
    variant_id: number;
    expected: number;
    counted: number;
    current: number | null;
};

export type UncountedVariant = VariantLabel & {
    variant_id: number;
    expected: number;
};
