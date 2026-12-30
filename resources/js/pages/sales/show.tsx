import { rich, t, tn } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileText, Printer, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import {
    InvoiceEmailsPanel,
    InvoicePrintPanel,
    ReprintInvoiceButton,
} from '@/components/invoice-panels';
import { PageHeader } from '@/components/page-header';
import { Price } from '@/components/price';
import { SendInvoiceDialog } from '@/components/send-invoice-dialog';
import { AmountRow } from '@/components/till-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { VariantName } from '@/components/variant-name';
import { formatCents, formatDateTime } from '@/lib/format';
import { paymentNames } from '@/lib/payments';
import { describePrint } from '@/lib/printing';
import { create as createReturn, show as showReturn } from '@/routes/returns';
import { index, reprint } from '@/routes/sales';
import { create as createInvoice } from '@/routes/sales/invoice';
import type { InvoiceDetail, SaleDetail, SaleLine } from '@/types';

const columns: Column<SaleLine>[] = [
    {
        key: 'name',
        header: t('Articolo'),
        cell: (line) => (
            <>
                <VariantName variant={line} withSize />
                {(line.stock_anomaly || line.inactive) && (
                    <span className="mt-1 flex flex-wrap gap-1">
                        {line.stock_anomaly && (
                            <Badge variant="outline">
                                {t('Giacenza non sufficiente')}
                            </Badge>
                        )}
                        {line.inactive && (
                            <Badge variant="outline">
                                {t('Era disattivato')}
                            </Badge>
                        )}
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'price',
        header: t('Prezzo'),
        numeric: true,
        cell: (line) => (
            <>
                <Price
                    price={{
                        price_cents: line.unit_price_cents,
                        list_price_cents: line.list_price_cents,
                    }}
                />
                {line.promotion && (
                    <span className="block text-xs wrap-anywhere text-muted-foreground">
                        {line.promotion}
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'qty',
        header: t('Pezzi'),
        numeric: true,
        cell: (line) => (
            <>
                {line.qty}
                {line.returned > 0 && (
                    <span className="block text-xs whitespace-nowrap text-muted-foreground">
                        {tn('reso :count|resi :count', line.returned)}
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'total',
        header: t('Importo'),
        numeric: true,
        cell: (line) => formatCents(line.total_cents),
    },
];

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
    const canReturn = auth.user.permissions.includes('returns.create');
    const canIssue = auth.user.permissions.includes('documents.issue');

    return (
        <>
            <Head title={sale.code} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={sale.code}
                    description={t(':when, :register, venduta da :user.', {
                        when: formatDateTime(sale.sold_at),
                        register: sale.register,
                        user: sale.user,
                    })}
                    actions={
                        <>
                            {canReturn && sale.remaining_pieces > 0 && (
                                <Button asChild size="lg" variant="outline">
                                    <Link
                                        href={createReturn({
                                            query: { vendita: sale.code },
                                        })}
                                    >
                                        <Undo2 />
                                        {t('Fai un reso')}
                                    </Link>
                                </Button>
                            )}
                            {canIssue && canInvoice && (
                                <Button asChild size="lg" variant="outline">
                                    <Link href={createInvoice(sale.id)}>
                                        <FileText />
                                        {t('Fai la fattura')}
                                    </Link>
                                </Button>
                            )}
                            {canIssue && (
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
                                        ? t('Stampa ricevuta')
                                        : t('Ristampa ricevuta')}
                                </Button>
                            )}
                        </>
                    }
                />
                <DataTable
                    columns={columns}
                    rows={sale.lines}
                    rowKey={(line) => line.id}
                    caption={t('Articoli venduti')}
                />
                <div className="grid items-start gap-4 md:grid-cols-2">
                    <section className="grid gap-2 rounded-xl border bg-card p-4">
                        <h2 className="font-semibold">{t('Pagamento')}</h2>
                        {sale.exchanged_cents > 0 && (
                            <AmountRow
                                label={
                                    <>
                                        {' '}
                                        {rich('Coperto dal reso :code', {
                                            code: sale.exchanged_from && (
                                                <ReturnLink
                                                    {...sale.exchanged_from}
                                                />
                                            ),
                                        })}{' '}
                                    </>
                                }
                                amount={formatCents(sale.exchanged_cents)}
                            />
                        )}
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
                                label={t('Totale')}
                                amount={formatCents(sale.total_cents)}
                            />
                        </div>
                        {sale.cash_received_cents !== null && (
                            <>
                                <AmountRow
                                    label={t('Contanti ricevuti')}
                                    amount={formatCents(
                                        sale.cash_received_cents,
                                    )}
                                />
                                <AmountRow
                                    label={t('Resto')}
                                    amount={formatCents(sale.change_cents)}
                                />
                            </>
                        )}
                    </section>
                    <section className="grid gap-2 rounded-xl border bg-card p-4">
                        <h2 className="font-semibold">{t('Ricevuta')}</h2>
                        <p className="text-sm wrap-anywhere">
                            {describePrint(sale.receipt)}
                        </p>
                    </section>
                </div>
                {sale.returns.length > 0 && (
                    <section className="grid gap-2 rounded-xl border bg-card p-4">
                        <h2 className="font-semibold">{t('Resi')}</h2>
                        <ul className="divide-y">
                            {sale.returns.map((record) => (
                                <li
                                    key={record.id}
                                    className="flex items-center justify-between gap-3 py-2 text-sm"
                                >
                                    <p className="min-w-0">
                                        <ReturnLink {...record} />
                                        <span className="block text-xs text-muted-foreground">
                                            {formatDateTime(record.returned_at)}
                                            ,{' '}
                                            {record.outcome === 'cambio'
                                                ? t('cambio')
                                                : t('rimborso')}
                                            {record.credit_note &&
                                                `, ${t('nota di credito :number', { number: record.credit_note })}`}
                                        </span>
                                    </p>
                                    <span className="font-semibold whitespace-nowrap tabular-nums">
                                        {formatCents(-record.total_cents)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {invoice && (
                    <section className="grid gap-4">
                        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div className="min-w-0">
                                <h2 className="text-lg font-semibold">
                                    {t('Fattura :number', {
                                        number: invoice.label,
                                    })}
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
                    {t('Una vendita non si modifica e non si elimina.')}
                </p>
            </div>
        </>
    );
}

/** Un reso registrato da un altro si vede, ma non si apre. */
function ReturnLink({
    id,
    code,
    can_open: canOpen,
}: {
    id: number;
    code: string;
    can_open: boolean;
}) {
    return canOpen ? (
        <Link
            href={showReturn(id)}
            className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-4"
        >
            {code}
        </Link>
    ) : (
        <span className="font-medium">{code}</span>
    );
}

ShowSale.layout = {
    breadcrumbs: [{ title: t('Vendite'), href: index() }],
};
