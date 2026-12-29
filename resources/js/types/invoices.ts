import type { PrintOutcome } from './printing';
import type { VariantLabel } from './stock';
import type { ReceiptResult } from './till';

/** I valori di App\Enums\CustomerKind. */
export type CustomerKind = 'privato' | 'azienda';

/** I valori di App\Enums\InvoiceType. */
export type InvoiceType = 'fattura' | 'nota_di_credito';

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
    type: InvoiceType;
    /** Per esempio 5/2027. */
    label: string;
    issued_at: string;
    customer: string;
    sale_code: string;
    total_cents: number;
    /** L'ultima stampa, se c'è. */
    print: PrintOutcome | null;
    /** La fattura corretta, solo per una nota di credito. */
    related: InvoiceReference | null;
    /** L'ultimo invio, se c'è. */
    email_status: EmailStatus | null;
};

export type InvoiceReference = { id: number; label: string };

export type InvoiceLine = VariantLabel & {
    code: string;
    qty: number;
    unit_price_cents: number;
    total_cents: number;
    vat_rate: number;
    /** Solo per un articolo venduto in promozione. */
    list_price_cents?: number;
    promotion?: string;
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
    /** L'indirizzo salvato con la fattura. */
    email: string | null;
    lines: InvoiceLine[];
    vat: VatRow[];
    emails: InvoiceEmail[];
    /** Il reso da cui nasce una nota di credito. */
    return: { id: number; code: string } | null;
    /** Le note che correggono questa fattura. */
    credit_notes: (InvoiceReference & {
        issued_at: string;
        total_cents: number;
    })[];
};

/** Quanto serve per stampare e inviare una fattura o una nota di credito. */
export type InvoiceDocument = Pick<
    InvoiceDetail,
    'id' | 'type' | 'label' | 'email' | 'print' | 'emails'
>;
