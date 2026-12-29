import type { InvoiceDocument } from './invoices';
import type { PrintOutcome } from './printing';
import type { PriceQuote } from './promotions';
import type { VariantLabel } from './stock';
import type { PaymentMethod } from './till';

/** I valori di App\Enums\ReturnReason. */
export type ReturnReason = 'taglia' | 'ripensamento' | 'difetto';

/** I valori di App\Enums\ReturnCondition. */
export type ReturnCondition = 'vendibile' | 'difettoso';

/** I valori di App\Enums\ReturnOutcome. */
export type ReturnOutcome = 'rimborso' | 'cambio';

export type ReturnableLine = VariantLabel & {
    id: number;
    /** Pezzi venduti. */
    qty: number;
    returned: number;
    remaining: number;
    list_price_cents: number;
    unit_price_cents: number;
    /** La promozione applicata, se c'è. */
    promotion: string | null;
};

/** Una vendita da cui rendere, anche di un altro: solo ciò che serve. */
export type ReturnableSale = {
    id: number;
    code: string;
    sold_at: string;
    total_cents: number;
    lines: ReturnableLine[];
    /** Quanto si può ancora rimborsare con ogni metodo. */
    refundable: Record<PaymentMethod, number>;
    terms: {
        days: number;
        /** L'ultimo giorno utile, compreso. */
        last_day: string;
        open: boolean;
        warranty_day: string;
        warranty_open: boolean;
    };
    /** Se c'è, il reso crea una nota di credito. */
    invoice: { label: string; has_email: boolean } | null;
};

/** Un nuovo articolo di un cambio, al prezzo di adesso. */
export type ExchangeItem = VariantLabel &
    PriceQuote & {
        variant_id: number;
        code: string;
        in_shop: number;
    };

/** Il reso da registrare, con gli importi mostrati. */
export type ReturnRequest = {
    client_uuid: string;
    sale_id: number;
    lines: {
        sale_line_id: number;
        qty: number;
        reason: ReturnReason;
        condition: ReturnCondition;
    }[];
    total_cents: number;
    items: { variant_id: number; qty: number }[];
    items_total_cents: number;
    cash_cents: number;
    card_cents: number;
    cash_received_cents: number | null;
    print_note: boolean;
    email_note: boolean;
};

export type ReturnSummary = {
    id: number;
    /** Per esempio R00000012. */
    code: string;
    returned_at: string;
    /** Chi l'ha registrato. */
    user: string;
    register: string;
    sale_code: string;
    outcome: ReturnOutcome;
    total_cents: number;
    /** Positiva se il cliente ha pagato, negativa se ha ricevuto. */
    difference_cents: number;
    /** Il numero della nota di credito, se c'è. */
    credit_note: string | null;
};

export type ReturnListItem = ReturnSummary & { pieces: number };

export type ReturnLine = VariantLabel & {
    id: number;
    qty: number;
    reason: ReturnReason;
    condition: ReturnCondition;
    unit_price_cents: number;
    total_cents: number;
};

type Amount = { method: PaymentMethod; amount_cents: number };

export type ReturnDetail = ReturnSummary & {
    sale_id: number;
    sold_at: string;
    lines: ReturnLine[];
    /** Quanto ha ricevuto davvero il cliente. */
    refunds: Amount[];
    receipt: PrintOutcome | null;
    exchange: {
        sale_id: number;
        code: string;
        total_cents: number;
        /** La differenza pagata dal cliente. */
        paid: Amount[];
        change_cents: number;
        receipt: PrintOutcome | null;
    } | null;
    note: (InvoiceDocument & { related_label: string | null }) | null;
};
