import type { PrintStatus } from './printing';
import type { VariantLabel } from './stock';
import type { ReceiptResult } from './till';

/** I valori di App\Enums\CustomerKind. */
export type CustomerKind = 'privato' | 'azienda';

/** I valori di App\Enums\EmailStatus. */
export type EmailStatus = 'in_attesa' | 'inviata' | 'errore';

/** Il cliente come si scrive nel modulo: nessun campo è mai assente. */
export type CustomerForm = {
    kind: CustomerKind;
    name: string;
    first_name: string;
    last_name: string;
    vat_number: string;
    tax_code: string;
    address: string;
    zip: string;
    city: string;
    province: string;
    sdi_code: string;
    pec: string;
    email: string;
};

/** Il cliente come lo salva il server: i campi che non servono sono vuoti. */
export type CustomerData = {
    [Field in keyof CustomerForm]: CustomerForm[Field] | null;
};

/** Cosa si può fare con le fatture in questo momento. */
export type Invoicing = {
    /** I dati dell'azienda che mancano: finché ce n'è, niente fattura. */
    missing: string[];
    mail_ready: boolean;
};

/** Cosa fare della fattura appena emessa. */
export type InvoiceDelivery = {
    print_invoice: boolean;
    print_receipt: boolean;
    email_invoice: boolean;
};

/** La fattura nella finestra che si apre dopo l'incasso. */
export type InvoiceResult = {
    id: number;
    label: string;
    customer: string;
    email: string | null;
    /** Vuota se la stampa non è stata chiesta. */
    print: ReceiptResult | null;
    /** Vuoto se l'email non è stata chiesta. */
    sending: {
        recipient: string | null;
        status: EmailStatus | null;
        problem: string | null;
    } | null;
};

export type InvoiceListItem = {
    id: number;
    /** Per esempio 5/2027. */
    label: string;
    issued_at: string;
    customer: string;
    sale_code: string;
    total_cents: number;
    /** L'ultima stampa, se c'è. */
    print: {
        status: PrintStatus;
        late: boolean;
        error: string | null;
        printer: string;
        sent_at: string;
    } | null;
    /** L'ultimo invio, se c'è. */
    email_status: EmailStatus | null;
};

export type InvoiceLine = VariantLabel & {
    code: string;
    qty: number;
    unit_price_cents: number;
    total_cents: number;
    vat_rate: number;
};

export type VatRow = {
    rate: number;
    taxable_cents: number;
    vat_cents: number;
    total_cents: number;
};

export type InvoiceEmail = {
    id: number;
    recipient: string;
    status: EmailStatus;
    error: string | null;
    user: string;
    created_at: string;
    sent_at: string | null;
};

export type InvoiceDetail = InvoiceListItem & {
    sale_id: number | null;
    register: string;
    user: string;
    customer_data: CustomerData;
    lines: InvoiceLine[];
    vat: VatRow[];
    emails: InvoiceEmail[];
};
