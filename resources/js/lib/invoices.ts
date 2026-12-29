import type {
    CustomerData,
    CustomerForm,
    EmailStatus,
    InvoiceType,
    Invoicing,
} from '@/types';

export const emptyCustomer: CustomerForm = {
    kind: 'privato',
    name: '',
    first_name: '',
    last_name: '',
    vat_number: '',
    tax_code: '',
    address: '',
    zip: '',
    city: '',
    province: '',
    sdi_code: '',
    pec: '',
    email: '',
};

/** Il codice salvato quando il cliente non ne ha dato uno: non si mostra. */
const NO_SDI_CODE = '0000000';

/** Le righe con i dati fiscali del cliente, solo quelle che ci sono. */
export function customerRows(customer: CustomerData): string[] {
    return [
        `${customer.address}, ${customer.zip} ${customer.city} (${customer.province})`,
        customer.vat_number && `Partita IVA ${customer.vat_number}`,
        customer.tax_code && `Codice fiscale ${customer.tax_code}`,
        customer.sdi_code &&
            customer.sdi_code !== NO_SDI_CODE &&
            `Codice destinatario ${customer.sdi_code}`,
        customer.pec && `PEC ${customer.pec}`,
        customer.email && `Email ${customer.email}`,
    ].filter((row): row is string => Boolean(row));
}

/** Perché ora non si può fare fattura; null se va tutto bene. */
export function invoicingProblem({ missing }: Invoicing): string | null {
    return missing.length === 0
        ? null
        : `Per fare fattura mancano i dati dell’azienda: ${missing.join(', ')}. Li scrive l’amministratore in Impostazioni.`;
}

export const invoiceTypes: Record<InvoiceType, string> = {
    fattura: 'Fattura',
    nota_di_credito: 'Nota di credito',
};

/** "Fattura 5/2027" oppure "Nota di credito 2/2027". */
export function invoiceTitle({
    type,
    label,
}: {
    type: InvoiceType;
    label: string;
}): string {
    return `${invoiceTypes[type]} ${label}`;
}

export const emailStatuses: Record<EmailStatus, string> = {
    in_attesa: 'In attesa',
    inviata: 'Inviata',
    errore: 'In errore',
};
