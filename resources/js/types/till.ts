import type { VariantLabel } from './stock';

export type RegisterOption = { id: number; name: string };

/** Prezzi e totali li calcola il server, in centesimi. */
export type CartLine = VariantLabel & {
    variant_id: number;
    qty: number;
    price_cents: number;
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
};

export type SuspendedCart = {
    id: number;
    suspended_at: string;
    user: string;
    register: string;
    pieces: number;
    total_cents: number;
};

export type TillState = {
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
