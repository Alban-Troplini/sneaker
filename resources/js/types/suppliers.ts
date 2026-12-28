export type SupplierOption = {
    id: number;
    name: string;
};

export type SupplierSummary = SupplierOption & {
    phone: string | null;
    active: boolean;
    products_count: number;
};

export type EditedSupplier = SupplierOption & {
    vat_number: string | null;
    email: string | null;
    phone: string | null;
    terms: string | null;
    active: boolean;
};

/** Le condizioni di un fornitore per un prodotto; i costi sono IVA esclusa. */
export type SupplierOffer = {
    supplier_id: number;
    name: string;
    active: boolean;
    supplier_code: string | null;
    last_cost_cents: number | null;
    /** Rispetto al costo più basso; vuoto se manca il costo o il fornitore è disattivato. */
    difference_cents: number | null;
    lead_days: number | null;
    min_qty: number | null;
};
