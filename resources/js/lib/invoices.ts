import { t } from '@/lib/i18n';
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
        customer.vat_number &&
            t('Partita IVA :vat_number', { vat_number: customer.vat_number }),
        customer.tax_code &&
            t('Codice fiscale :tax_code', { tax_code: customer.tax_code }),
        customer.sdi_code &&
            customer.sdi_code !== NO_SDI_CODE &&
            t('Codice destinatario :sdi_code', { sdi_code: customer.sdi_code }),
        customer.pec && `PEC ${customer.pec}`,
        customer.email && t('Email :email', { email: customer.email }),
    ].filter((row): row is string => Boolean(row));
}

/** Perché ora non si può fare fattura; null se va tutto bene. */
export function invoicingProblem({ missing }: Invoicing): string | null {
    return missing.length === 0
        ? null
        : t(
              'Per fare fattura mancano i dati dell’azienda: :fields. Li scrive l’amministratore in Impostazioni.',
              { fields: missing.join(', ') },
          );
}

export const invoiceTypes: Record<InvoiceType, string> = {
    fattura: t('Fattura'),
    nota_di_credito: t('Nota di credito'),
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
    in_attesa: t('In attesa'),
    inviata: t('Inviata'),
    errore: t('In errore'),
};
