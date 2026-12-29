import type { PrintStatus } from './printing';
import type { VariantLabel } from './stock';
import type { PaymentMethod } from './till';

export type SaleSummary = {
    id: number;
    code: string;
    sold_at: string;
    user: string;
    register: string;
    total_cents: number;
    payments: { method: PaymentMethod; amount_cents: number }[];
};

export type SaleListItem = SaleSummary & {
    pieces: number;
    /** Il numero della fattura, se c'è. */
    invoice: string | null;
};

/** Prezzi e importi sono quelli del momento della vendita. */
export type SaleLine = VariantLabel & {
    id: number;
    qty: number;
    unit_price_cents: number;
    total_cents: number;
    /** In negozio ne risultavano meno di quelli venduti. */
    stock_anomaly: boolean;
    /** Era disattivato, ma stava già nel carrello. */
    inactive: boolean;
};

export type SaleDetail = SaleSummary & {
    cash_received_cents: number | null;
    change_cents: number;
    lines: SaleLine[];
    /** L'ultima stampa della ricevuta, se c'è. */
    receipt: {
        status: PrintStatus;
        late: boolean;
        error: string | null;
        printer: string;
        sent_at: string;
    } | null;
};

export type Closing = {
    id: number;
    register: string;
    opened_at: string;
    opened_by: string;
    closed_at: string;
    closed_by: string;
    opening_cents: number;
    expected_cents: number;
    counted_cents: number;
};
