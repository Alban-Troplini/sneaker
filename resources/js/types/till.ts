import type { InvoiceResult } from './invoices';
import type { PriceQuote } from './promotions';
import type { VariantLabel } from './stock';

export type RegisterOption = { id: number; name: string };

/** Prezzi e totali li calcola il server, in centesimi. */
export type CartLine = VariantLabel &
    PriceQuote & {
        variant_id: number;
        qty: number;
        total_cents: number;
        /** Il prezzo alla sospensione, solo se da allora è cambiato. */
        old_price_cents: number | null;
        /** I pezzi che risultano in negozio: può essere negativo. */
        in_shop: number;
        active: boolean;
    };

export type Cart = {
    id: number;
    lines: CartLine[];
    pieces: number;
    total_cents: number;
    /** Quanto costerebbe in più senza promozioni. */
    saved_cents: number;
};

export type SuspendedCart = {
    id: number;
    suspended_at: string;
    user: string;
    register: string;
    pieces: number;
    total_cents: number;
};

/** L'apertura in corso di una cassa. */
export type TillSession = {
    id: number;
    opened_at: string;
    user: string;
    opening_cents: number;
    /** Fondo più contanti incassati fin qui, meno i rimborsi. */
    expected_cents: number;
    /** Rimborsi in contanti, già tolti dagli attesi. */
    refunds_cents: number;
    /** Aperta un altro giorno. */
    old: boolean;
};

export type TillState = {
    /** Vuota se la cassa è chiusa. */
    session: TillSession | null;
    /** Vuoto se la cassa non ha articoli nel carrello. */
    cart: Cart | null;
    suspended: SuspendedCart[];
};

export type AddedVariant = VariantLabel & { qty: number };

export type Register = RegisterOption & {
    receipt_printer_id: number | null;
    invoice_printer_id: number | null;
    active: boolean;
};

export type RegisterPrinter = { name: string; active: boolean };

export type RegisterListItem = Register & {
    receipt_printer: RegisterPrinter | null;
    invoice_printer: RegisterPrinter | null;
};

/** I valori di App\Enums\PaymentMethod. */
export type PaymentMethod = 'contanti' | 'carta';

/** Come paga il cliente. La somma è uguale al totale mostrato. */
export type SalePayment = {
    client_uuid: string;
    cart_id: number;
    total_cents: number;
    cash_cents: number;
    card_cents: number;
    /** Quanto dà il cliente, resto compreso. */
    cash_received_cents: number | null;
};

export type ReceiptResult = {
    printer: string | null;
    /** Perché non è stampata; vuoto se il file è nella cartella. */
    problem: string | null;
};

export type ClosedSale = {
    id: number;
    code: string;
    total_cents: number;
    has_cash: boolean;
    has_card: boolean;
    change_cents: number;
};

export type SaleResult = {
    sale: ClosedSale;
    /** Vuota se è stata chiesta solo la fattura. */
    receipt: ReceiptResult | null;
    invoice: InvoiceResult | null;
};

export type ClosingResult = {
    opening_cents: number;
    expected_cents: number;
    refunds_cents: number;
    counted_cents: number;
    closed_at: string;
    user: string;
};
