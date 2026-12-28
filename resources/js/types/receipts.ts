export type ReceiptSummary = {
    id: number;
    supplier: string;
    location: string;
    document_no: string | null;
    /** Solo il giorno: "2026-12-30". */
    received_at: string;
    confirmed: boolean;
};

/** I costi dei carichi sono IVA esclusa. */
export type ReceiptListItem = ReceiptSummary & {
    pieces: number;
    total_cents: number;
};

export type ReceiptDetail = ReceiptSummary & {
    user: string;
    confirmed_at: string | null;
};

/** Un modello in un colore e a un costo, con i pezzi per taglia. */
export type ReceiptRow = {
    id: number;
    product_id: number;
    name: string;
    brand: string;
    color: string;
    sizes: { size: string; qty: number }[];
    unit_cost_cents: number;
};

export type EditedReceipt = {
    id: number;
    supplier_id: number;
    location_id: number;
    document_no: string | null;
    received_at: string;
    items: {
        product_id: number;
        unit_cost_cents: number;
        quantities: { variant_id: number; qty: number }[];
    }[];
};

/** Un articolo che si può aggiungere a un carico. */
export type ReceiptProduct = {
    id: number;
    name: string;
    brand: string;
    variants: { id: number; color: string; size: string }[];
    last_costs: { supplier_id: number; cents: number }[];
};

export type LocationOption = {
    id: number;
    name: string;
};

/** `avg_cost` è in euro con quattro decimali; vuoto se non è mai arrivata merce. */
export type VariantCost = {
    id: number;
    color: string;
    size: string;
    active: boolean;
    stock: number;
    avg_cost: string | null;
};

export type CostChange = {
    id: number;
    receipt_id: number;
    received_at: string;
    supplier: string;
    variant: string;
    qty: number;
    unit_cost_cents: number;
};
