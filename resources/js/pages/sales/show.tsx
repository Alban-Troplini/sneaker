import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileText, Printer } from 'lucide-react';
import { useState } from 'react';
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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { VariantName } from '@/components/variant-name';
import { formatCents, formatDateTime } from '@/lib/format';
import { paymentNames } from '@/lib/payments';
import { index, reprint } from '@/routes/sales';
import { create as createInvoice } from '@/routes/sales/invoice';
import type { InvoiceDetail, SaleDetail, SaleLine } from '@/types';

const columns: Column<SaleLine>[] = [
    {
        key: 'name',
        header: 'Articolo',
        cell: (line) => (
            <>
                <VariantName variant={line} withSize />
                {(line.stock_anomaly || line.inactive) && (
                    <span className="mt-1 flex flex-wrap gap-1">
                        {line.stock_anomaly && (
                            <Badge variant="outline">
                                Giacenza non sufficiente
                            </Badge>
                        )}
                        {line.inactive && (
                            <Badge variant="outline">Era disattivato</Badge>
                        )}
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
        key: 'total',
        header: 'Importo',
        numeric: true,
        cell: (line) => formatCents(line.total_cents),
    },
];

function describeReceipt({ receipt }: SaleDetail): string {
    if (receipt === null) {
        return 'Non è mai stata mandata in stampa.';
    }

    const when = formatDateTime(receipt.sent_at);

    if (receipt.status === 'stampata') {
        return `Stampata su ${receipt.printer}, ${when}.`;
    }

    if (receipt.status === 'errore') {
        return `Non stampata. ${receipt.error ?? 'Il servizio di stampa non è riuscito a stamparla.'}`;
    }

    return receipt.late
        ? `In attesa dalle ${when} su ${receipt.printer}: controlla la stampante.`
        : `In attesa su ${receipt.printer}.`;
}

type Props = {
    sale: SaleDetail;
    invoice: InvoiceDetail | null;
    /** Vero se la fattura si può ancora fare: solo nel giorno della vendita. */
    can_invoice: boolean;
    mail_ready: boolean;
};

export default function ShowSale({
    sale,
    invoice,
    can_invoice: canInvoice,
    mail_ready: mailReady,
}: Props) {
    const { auth } = usePage().props;
    const [printing, setPrinting] = useState(false);
    const canIssue = auth.user.permissions.includes('documents.issue');

    return (
        <>
            <Head title={sale.code} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={sale.code}
                    description={`${formatDateTime(sale.sold_at)}, ${sale.register}, venduta da ${sale.user}.`}
                    actions={
                        canIssue && (
                            <>
                                {canInvoice && (
                                    <Button asChild size="lg" variant="outline">
                                        <Link href={createInvoice(sale.id)}>
                                            <FileText />
                                            Fai la fattura
                                        </Link>
                                    </Button>
                                )}
                                <Button
                                    size="lg"
                                    variant={invoice ? 'outline' : 'default'}
                                    disabled={printing}
                                    onClick={() =>
                                        router.post(
                                            reprint(sale.id),
                                            {},
                                            {
                                                preserveScroll: true,
                                                onStart: () =>
                                                    setPrinting(true),
                                                onFinish: () =>
                                                    setPrinting(false),
                                            },
                                        )
                                    }
                                >
                                    {printing ? <Spinner /> : <Printer />}
                                    {sale.receipt === null
                                        ? 'Stampa ricevuta'
                                        : 'Ristampa ricevuta'}
                                </Button>
                            </>
                        )
                    }
                />
                <DataTable
                    columns={columns}
                    rows={sale.lines}
                    rowKey={(line) => line.id}
                    caption="Articoli venduti"
                />
                <div className="grid items-start gap-4 md:grid-cols-2">
                    <section className="grid gap-2 rounded-xl border bg-card p-4">
                        <h2 className="font-semibold">Pagamento</h2>
                        {sale.payments.map(({ method, amount_cents }) => (
                            <AmountRow
                                key={method}
                                label={paymentNames[method]}
                                amount={formatCents(amount_cents)}
                            />
                        ))}
                        <div className="border-t pt-2">
                            <AmountRow
                                strong
                                label="Totale"
                                amount={formatCents(sale.total_cents)}
                            />
                        </div>
                        {sale.cash_received_cents !== null && (
                            <>
                                <AmountRow
                                    label="Contanti ricevuti"
                                    amount={formatCents(
                                        sale.cash_received_cents,
                                    )}
                                />
                                <AmountRow
                                    label="Resto"
                                    amount={formatCents(sale.change_cents)}
                                />
                            </>
                        )}
                    </section>
                    <section className="grid gap-2 rounded-xl border bg-card p-4">
                        <h2 className="font-semibold">Ricevuta</h2>
                        <p className="text-sm wrap-anywhere">
                            {describeReceipt(sale)}
                        </p>
                    </section>
                </div>
                {invoice && (
                    <section className="grid gap-4">
                        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div className="min-w-0">
                                <h2 className="text-lg font-semibold">
                                    Fattura {invoice.label}
                                </h2>
                                <p className="text-sm wrap-anywhere text-muted-foreground">
                                    {invoice.customer},{' '}
                                    {formatDateTime(invoice.issued_at)}
                                </p>
                            </div>
                            {canIssue && (
                                <div className="flex flex-col gap-2 sm:flex-row md:shrink-0">
                                    <SendInvoiceDialog
                                        invoice={invoice}
                                        mailReady={mailReady}
                                    />
                                    <ReprintInvoiceButton invoice={invoice} />
                                </div>
                            )}
                        </div>
                        <div className="grid items-start gap-4 md:grid-cols-2">
                            <InvoicePrintPanel print={invoice.print} />
                            <InvoiceEmailsPanel
                                emails={invoice.emails}
                                mailReady={mailReady}
                            />
                        </div>
                    </section>
                )}
                <p className="text-sm text-muted-foreground">
                    Una vendita non si modifica e non si elimina.
                </p>
            </div>
        </>
    );
}

ShowSale.layout = {
    breadcrumbs: [{ title: 'Vendite', href: index() }],
};
