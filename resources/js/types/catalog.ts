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
    active: boolean;
    photo_url: string | null;
};
