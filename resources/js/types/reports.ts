import type { DefectRate } from './ratings';
import type { ReturnReason } from './returns';
import type { VariantLabel } from './stock';

export type ReportPeriodKind =
    | 'oggi'
    | 'ieri'
    | 'settimana'
    | 'mese'
    | 'anno'
    | 'date';

export type ReportPeriod = {
    kind: ReportPeriodKind;
    /** Primo e ultimo giorno, tutti e due compresi. */
    from: string;
    to: string;
    label: string;
    /** Il periodo del confronto; vuoto se quello di adesso non è cominciato. */
    previous_label: string | null;
    /** Non è ancora finito. */
    running: boolean;
};

/** Gli stessi numeri per il negozio, un venditore o un periodo. */
export type ReportFigures = {
    net_cents: number;
    /** Tutte le vendite, cambi compresi. */
    sales: number;
    exchanges: number;
    sold_cents: number;
    returns: number;
    returned_cents: number;
    /** Le vendite che non nascono da un cambio. */
    receipts: number;
    /** Vuoti se non ci sono scontrini. */
    average_receipt_cents: number | null;
    pieces_per_receipt_tenths: number | null;
};

/** Il denaro vero, solo per chi vede tutto il negozio. */
export type ReportMoney = {
    taken_cents: number;
    refunded_cents: number;
    cash_cents: number;
    card_cents: number;
    exchanged_cents: number;
};

export type ReportTimeline = {
    unit: 'ora' | 'giorno' | 'mese';
    rows: {
        key: string;
        label: string;
        net_cents: number;
        sales: number;
        returns: number;
    }[];
};

export type ReturnReasonRow = {
    reason: ReturnReason;
    pieces: number;
    value_cents: number;
};

export type ClosingCheckAmount = {
    label: string;
    report_cents: number;
    /** La parte delle stesse casse che cade fuori dal periodo. */
    elsewhere_cents: number;
    closings_cents: number;
    difference_cents: number;
};

/** Una cassa di cui c'è qualcosa da dire. */
export type ClosingCheckRow = {
    id: number;
    register: string;
    opened_at: string;
    /** Vuoto se è ancora aperta. */
    closed_at: string | null;
    /** Sta in parte fuori dal periodo. */
    across: boolean;
    here_cents: number;
    elsewhere_cents: number;
    /** Cosa non torna; di solito vuoto. */
    problems: string[];
};

export type ClosingCheck = {
    matches: boolean;
    sessions: number;
    open: number;
    amounts: ClosingCheckAmount[];
    rows: ClosingCheckRow[];
};

export type SellerFigures = ReportFigures & {
    id: number;
    name: string;
    active: boolean;
};

export type MarginView = 'categoria' | 'marca' | 'prodotto';

/** Senza IVA e già tolti i resi; `gross_cents` è l'incasso, IVA inclusa. */
export type MarginFigures = {
    pieces: number;
    gross_cents: number;
    revenue_cents: number;
    cost_cents: number;
    /** Vuoto se ci sono solo pezzi senza costo. */
    margin_cents: number | null;
    margin_tenths: number | null;
    unknown_pieces: number;
    unknown_cents: number;
};

export type MarginRow = {
    id: number;
    label: string;
    detail: string | null;
    /** Ciò che sta proprio nella categoria aperta, non in una sottocategoria. */
    own: boolean;
    /** Contiene sottocategorie da aprire. */
    drill: boolean;
    figures: MarginFigures;
};

export type ProductDefects = {
    id: number;
    name: string;
    brand: string;
    /** Tornati per difetto nel periodo. */
    pieces: number;
    /** Da sempre. */
    defects: DefectRate;
};

export type AnomalyLine = VariantLabel & {
    id: number;
    sale_id: number;
    sale_code: string;
    sold_at: string;
    seller: string;
    register: string;
    variant_code: string;
    qty: number;
    stock_anomaly: boolean;
    inactive: boolean;
};

export type ClosingDifference = {
    id: number;
    register: string;
    closed_at: string;
    closed_by: string;
    expected_cents: number;
    counted_cents: number;
};
