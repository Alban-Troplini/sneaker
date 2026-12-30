import type { LowestPrice, PriceQuote } from './promotions';

export type Brand = {
    id: number;
    name: string;
};

export type SizeSystem = {
    id: number;
    name: string;
    sizes: string[];
};

/** `path` è il percorso completo, per esempio "Scarpe / Running". */
export type CategoryOption = {
    id: number;
    path: string;
    size_system_id: number;
    /** La soglia di sotto scorta che vale lì, anche se viene da più sopra. */
    min_stock: number | null;
};

export type ProductSummary = {
    id: number;
    name: string;
    brand: string;
    category: string;
    base_price_cents: number;
    active: boolean;
    photo_url: string | null;
};

export type EditedProduct = {
    id: number;
    name: string;
    brand_id: number;
    category_id: number;
    season: string | null;
    materials: string | null;
    description: string | null;
    base_price_cents: number;
    vat_rate: number;
    /** Vuota: vale quella della categoria. */
    min_stock: number | null;
    active: boolean;
    photo_url: string | null;
};

/** Una taglia con il suo id, per la griglia delle varianti. */
export type SizeOption = {
    id: number;
    value: string;
};

/** Le taglie attive di un colore; `original` è il nome già salvato. */
export type ColorRow = {
    original: string | null;
    name: string;
    size_ids: number[];
};

export type VariantSummary = {
    id: number;
    code: string;
    color: string;
    size: string;
    active: boolean;
};

/** `price_cents` è vuoto se la variante usa il prezzo base. */
export type VariantPrice = {
    id: number;
    color: string;
    size: string;
    price_cents: number | null;
};

/**
 * `variant` è vuoto per il prezzo base, `valid_to` se non si sa quando finisce,
 * `promotion` se è un prezzo di listino.
 */
export type PriceChange = {
    id: number;
    variant: string | null;
    price_cents: number;
    promotion: string | null;
    in_force: boolean;
    valid_from: string;
    valid_to: string | null;
    user: string | null;
};

export type Article = PriceQuote & {
    id: number;
    code: string;
    product_id: number;
    name: string;
    brand: string;
    category: string;
    color: string;
    size: string;
    lowest: LowestPrice | null;
    active: boolean;
    photo_url: string | null;
};
