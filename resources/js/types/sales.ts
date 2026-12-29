import type { PrintOutcome } from './printing';
import type { ReturnOutcome } from './returns';
import type { VariantLabel } from './stock';
import type { PaymentMethod } from './till';

export type SaleSummary = {
    id: number;
    code: string;
    sold_at: string;
    user: string;
    register: string;
    total_cents: number;
    /** Il denaro vero: vuoto se un cambio era alla pari. */
    payments: { method: PaymentMethod; amount_cents: number }[];
    /** In un cambio, la parte pagata con i pezzi resi. */
    exchanged_cents: number;
};

export type SaleListItem = SaleSummary & {
    pieces: number;
    /** Pezzi già resi. */
    returned: number;
    /** Il numero della fattura, se c'è. */
    invoice: string | null;
};

/** Prezzi e importi sono quelli del momento della vendita. */
export type SaleLine = VariantLabel & {
    id: number;
    qty: number;
    returned: number;
    list_price_cents: number;
    unit_price_cents: number;
    /** La promozione applicata, se c'è. */
    promotion: string | null;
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
    receipt: PrintOutcome | null;
    returns: {
        id: number;
        code: string;
        returned_at: string;
        outcome: ReturnOutcome;
        total_cents: number;
        credit_note: string | null;
        /** Falso se l'ha registrato un altro. */
        can_open: boolean;
    }[];
    /** Il reso da cui è nata, se è la nuova vendita di un cambio. */
    exchanged_from: { id: number; code: string; can_open: boolean } | null;
    /** Pezzi che si possono ancora rendere. */
    remaining_pieces: number;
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
    /** Il denaro incassato e rimborsato; i rimborsi sono positivi. */
    sales: Record<PaymentMethod, number>;
    refunds: Record<PaymentMethod, number>;
    /** La parte dei cambi coperta dai pezzi resi: non è denaro. */
    exchanged_cents: number;
};
