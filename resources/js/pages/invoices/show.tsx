import { Head, Link } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import {
    InvoiceEmailsPanel,
    InvoicePrintPanel,
    ReprintInvoiceButton,
} from '@/components/invoice-panels';
import { PageHeader } from '@/components/page-header';
import { SendInvoiceDialog } from '@/components/send-invoice-dialog';
import { AmountRow } from '@/components/till-dialog';
import { VariantName } from '@/components/variant-name';
import { formatCents, formatDateTime } from '@/lib/format';
import { customerRows, invoiceTitle } from '@/lib/invoices';
import { index, show as showInvoice } from '@/routes/invoices';
import { show as showReturn } from '@/routes/returns';
import { show as showSale } from '@/routes/sales';
import type { InvoiceDetail, InvoiceLine } from '@/types';

const columns: Column<InvoiceLine>[] = [
    {
        key: 'name',
        header: 'Articolo',
        cell: (line) => (
            <>
                <VariantName variant={line} withSize />
                {line.promotion && line.list_price_cents !== undefined && (
                    <span className="block text-xs wrap-anywhere text-muted-foreground">
                        Prezzo pieno {formatCents(line.list_price_cents)},
                        sconto {line.promotion}
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'price',
        header: 'Prezzo',
        numeric: true,
        cell: (line) => formatCents(line.unit_price_cents),
    },
    { key: 'qty', header: 'Pezzi', numeric: true, cell: (line) => line.qty },
    {
        key: 'vat',
        header: 'IVA',
        numeric: true,
        cell: (line) => `${line.vat_rate}%`,
    },
    {
        key: 'total',
        header: 'Importo',
        numeric: true,
        cell: (line) => formatCents(line.total_cents),
    },
];

type Props = { invoice: InvoiceDetail; mail_ready: boolean };

export default function ShowInvoice({ invoice, mail_ready: mailReady }: Props) {
    const credit = invoice.type === 'nota_di_credito';

    return (
        <>
            <Head title={invoiceTitle(invoice)} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={invoiceTitle(invoice)}
                    description={`${formatDateTime(invoice.issued_at)}, ${invoice.register}, emessa da ${invoice.user}.`}
                    actions={
                        <>
                            <SendInvoiceDialog
                                invoice={invoice}
                                mailReady={mailReady}
                            />
                            <ReprintInvoiceButton invoice={invoice} />
                        </>
                    }
                />
                <DataTable
                    columns={columns}
                    rows={invoice.lines}
                    rowKey={(line) => line.code}
                    caption={credit ? 'Articoli resi' : 'Articoli fatturati'}
                />
                <div className="grid items-start gap-4 md:grid-cols-2">
                    <section className="grid gap-1 rounded-xl border bg-card p-4 text-sm">
                        <h2 className="mb-1 text-base font-semibold">
                            Cliente
                        </h2>
                        <p className="font-medium wrap-anywhere">
                            {invoice.customer}
                        </p>
                        {customerRows(invoice.customer_data).map((row) => (
                            <p
                                key={row}
                                className="wrap-anywhere text-muted-foreground"
                            >
                                {row}
                            </p>
                        ))}
                    </section>
                    <section className="grid gap-2 rounded-xl border bg-card p-4">
                        <h2 className="font-semibold">Riepilogo IVA</h2>
                        {invoice.vat.map((row) => (
                            <div key={row.rate} className="grid gap-1">
                                <AmountRow
                                    label={`Imponibile ${row.rate}%`}
                                    amount={formatCents(row.taxable_cents)}
                                />
                                <AmountRow
                                    label={`IVA ${row.rate}%`}
                                    amount={formatCents(row.vat_cents)}
                                />
                            </div>
                        ))}
                        <div className="border-t pt-2">
                            <AmountRow
                                strong
                                label={credit ? 'Totale a credito' : 'Totale'}
                                amount={formatCents(invoice.total_cents)}
                            />
                        </div>
                    </section>
                    <InvoicePrintPanel print={invoice.print} />
                    <InvoiceEmailsPanel
                        emails={invoice.emails}
                        mailReady={mailReady}
                    />
                </div>
                {invoice.related && (
                    <p className="text-sm">
                        <DocumentLink href={showInvoice(invoice.related.id)}>
                            Corregge la fattura {invoice.related.label}
                        </DocumentLink>
                    </p>
                )}
                {invoice.credit_notes.length > 0 && (
                    <section className="grid gap-2 rounded-xl border bg-card p-4">
                        <h2 className="font-semibold">Note di credito</h2>
                        {invoice.credit_notes.map((note) => (
                            <AmountRow
                                key={note.id}
                                label={
                                    <>
                                        <DocumentLink
                                            href={showInvoice(note.id)}
                                        >
                                            Nota di credito {note.label}
                                        </DocumentLink>
                                        , {formatDateTime(note.issued_at)}
                                    </>
                                }
                                amount={formatCents(-note.total_cents)}
                            />
                        ))}
                    </section>
                )}
                <p className="text-sm text-muted-foreground">
                    {invoice.return && (
                        <DocumentLink href={showReturn(invoice.return.id)}>
                            Reso {invoice.return.code}
                        </DocumentLink>
                    )}
                    {invoice.return && ' · '}
                    {invoice.sale_id !== null && (
                        <DocumentLink href={showSale(invoice.sale_id)}>
                            Vendita {invoice.sale_code}
                        </DocumentLink>
                    )}
                    <span className="block">
                        {credit ? 'Una nota di credito' : 'Una fattura'} emessa
                        non si modifica e non si elimina.
                    </span>
                </p>
            </div>
        </>
    );
}

function DocumentLink({
    href,
    children,
}: {
    href: ComponentProps<typeof Link>['href'];
    children: ReactNode;
}) {
    return (
        <Link
            href={href}
            className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
        >
            {children}
        </Link>
    );
}

ShowInvoice.layout = {
    breadcrumbs: [{ title: 'Fatture', href: index() }],
};
