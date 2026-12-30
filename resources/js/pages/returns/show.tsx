import { t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import {
    InvoiceEmailsPanel,
    InvoicePrintPanel,
    ReprintInvoiceButton,
} from '@/components/invoice-panels';
import { PageHeader } from '@/components/page-header';
import { SendInvoiceDialog } from '@/components/send-invoice-dialog';
import { AmountRow, BigAmount } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { VariantName } from '@/components/variant-name';
import { formatCents, formatDateTime } from '@/lib/format';
import { paymentNames } from '@/lib/payments';
import { describePrint } from '@/lib/printing';
import { returnReasons } from '@/lib/returns';
import { show as showInvoice } from '@/routes/invoices';
import { index, reprint } from '@/routes/returns';
import { show as showSale } from '@/routes/sales';
import { create as createInvoice } from '@/routes/sales/invoice';
import type { ReturnDetail, ReturnLine } from '@/types';

const columns: Column<ReturnLine>[] = [
    {
        key: 'name',
        header: t('Articolo'),
        cell: (line) => <VariantName variant={line} withSize />,
    },
    {
        key: 'reason',
        header: t('Motivo'),
        cell: (line) => (
            <>
                <span className="block">{returnReasons[line.reason]}</span>
                <span className="block text-xs text-muted-foreground">
                    {line.condition === 'vendibile'
                        ? t('Vendibile, in Negozio')
                        : t('Difettoso, in Difettosi')}
                </span>
            </>
        ),
    },
    {
        key: 'price',
        header: t('Prezzo pagato'),
        numeric: true,
        cell: (line) => formatCents(line.unit_price_cents),
    },
    { key: 'qty', header: t('Pezzi'), numeric: true, cell: (line) => line.qty },
    {
        key: 'total',
        header: t('Importo'),
        numeric: true,
        cell: (line) => formatCents(line.total_cents),
    },
];

type Props = {
    record: ReturnDetail;
    /** Falso se la vendita è di un altro. */
    can_open_sale: boolean;
    can_open_exchange: boolean;
    can_open_note: boolean;
    /** Vero se la vendita resa aveva la fattura e quella nuova può ancora averla. */
    can_invoice_exchange: boolean;
    mail_ready: boolean;
};

export default function ShowReturn({
    record,
    can_open_sale: canOpenSale,
    can_open_exchange: canOpenExchange,
    can_open_note: canOpenNote,
    can_invoice_exchange: canInvoiceExchange,
    mail_ready: mailReady,
}: Props) {
    const { auth } = usePage().props;
    const [printing, setPrinting] = useState(false);
    const canIssue = auth.user.permissions.includes('documents.issue');
    const { exchange, note } = record;

    return (
        <>
            <Head title={t('Reso :code', { code: record.code })} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={t('Reso :code', { code: record.code })}
                    description={t(':when, :register, registrato da :user.', {
                        when: formatDateTime(record.returned_at),
                        register: record.register,
                        user: record.user,
                    })}
                    actions={
                        <Button
                            size="lg"
                            disabled={printing}
                            onClick={() =>
                                router.post(
                                    reprint(record.id),
                                    {},
                                    {
                                        preserveScroll: true,
                                        onStart: () => setPrinting(true),
                                        onFinish: () => setPrinting(false),
                                    },
                                )
                            }
                        >
                            {printing ? <Spinner /> : <Printer />}
                            {record.receipt === null
                                ? t('Stampa ricevuta')
                                : t('Ristampa ricevuta')}
                        </Button>
                    }
                />
                {exchange !== null && exchange.change_cents > 0 && (
                    <BigAmount
                        label={t('Resto da dare')}
                        amount={formatCents(exchange.change_cents)}
                        tone="success"
                    />
                )}
                <DataTable
                    wide
                    columns={columns}
                    rows={record.lines}
                    rowKey={(line) => line.id}
                    caption={t('Articoli resi')}
                />
                <div className="grid items-start gap-4 md:grid-cols-2">
                    <Panel
                        title={exchange === null ? t('Rimborso') : t('Cambio')}
                    >
                        <AmountRow
                            label={t('Valore del reso')}
                            amount={formatCents(record.total_cents)}
                        />
                        {exchange && (
                            <AmountRow
                                label={t('Nuova vendita :code', {
                                    code: exchange.code,
                                })}
                                amount={formatCents(exchange.total_cents)}
                            />
                        )}
                        <div className="border-t pt-2">
                            <AmountRow
                                strong
                                label={
                                    record.difference_cents > 0
                                        ? t('Il cliente ha pagato')
                                        : record.difference_cents < 0
                                          ? t('Il cliente ha ricevuto')
                                          : t('Alla pari')
                                }
                                amount={formatCents(
                                    Math.abs(record.difference_cents),
                                )}
                            />
                        </div>
                        {[...record.refunds, ...(exchange?.paid ?? [])].map(
                            ({ method, amount_cents: cents }) => (
                                <AmountRow
                                    key={method}
                                    label={paymentNames[method]}
                                    amount={formatCents(cents)}
                                />
                            ),
                        )}
                    </Panel>
                    <Panel title={t('Vendite')}>
                        <SaleLink
                            id={record.sale_id}
                            canOpen={canOpenSale}
                            detail={formatDateTime(record.sold_at)}
                        >
                            {t('Vendita :code', { code: record.sale_code })}
                        </SaleLink>
                        {exchange && (
                            <SaleLink
                                id={exchange.sale_id}
                                canOpen={canOpenExchange}
                                detail={t(
                                    'Nata da questo cambio: si può rendere a sua volta.',
                                )}
                            >
                                {t('Nuova vendita :code', {
                                    code: exchange.code,
                                })}
                            </SaleLink>
                        )}
                        {exchange && canInvoiceExchange && canIssue && (
                            <p className="text-sm">
                                {t('La nuova vendita ha solo la ricevuta.')}{' '}
                                <Link
                                    href={createInvoice(exchange.sale_id)}
                                    className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
                                >
                                    {t('Fai la fattura, solo per oggi')}
                                </Link>
                            </p>
                        )}
                    </Panel>
                    <Panel title={t('Ricevuta di reso')}>
                        <p className="text-sm wrap-anywhere">
                            {describePrint(record.receipt)}
                        </p>
                    </Panel>
                    {exchange && (
                        <Panel title={t('Ricevuta della nuova vendita')}>
                            <p className="text-sm wrap-anywhere">
                                {describePrint(exchange.receipt)}
                            </p>
                            {canOpenExchange && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Si ristampa dalla pagina della nuova vendita.',
                                    )}
                                </p>
                            )}
                        </Panel>
                    )}
                </div>
                {note && (
                    <section className="grid gap-4">
                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div className="min-w-0">
                                <h2 className="text-lg font-semibold">
                                    {t('Nota di credito :number', {
                                        number: note.label,
                                    })}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t('Corregge la fattura :number.', {
                                        number: note.related_label ?? '',
                                    })}
                                    {canOpenNote && (
                                        <>
                                            {' '}
                                            <Link
                                                href={showInvoice(note.id)}
                                                className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
                                            >
                                                {t('Apri la nota')}
                                            </Link>
                                        </>
                                    )}
                                </p>
                            </div>
                            {canIssue && (
                                <div className="flex flex-col gap-2 sm:flex-row lg:shrink-0">
                                    <SendInvoiceDialog
                                        invoice={note}
                                        mailReady={mailReady}
                                    />
                                    <ReprintInvoiceButton invoice={note} />
                                </div>
                            )}
                        </div>
                        <div className="grid items-start gap-4 md:grid-cols-2">
                            <InvoicePrintPanel print={note.print} />
                            <InvoiceEmailsPanel
                                emails={note.emails}
                                mailReady={mailReady}
                            />
                        </div>
                    </section>
                )}
                <p className="text-sm text-muted-foreground">
                    {t('Un reso registrato non si modifica e non si elimina.')}
                </p>
            </div>
        </>
    );
}

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="grid gap-2 rounded-xl border bg-card p-4">
            <h2 className="font-semibold">{title}</h2>
            {children}
        </section>
    );
}

function SaleLink({
    id,
    canOpen,
    detail,
    children,
}: {
    id: number;
    canOpen: boolean;
    detail: string;
    children: ReactNode;
}) {
    return (
        <p className="text-sm">
            {canOpen ? (
                <Link
                    href={showSale(id)}
                    className="flex min-h-11 items-center font-medium text-primary underline underline-offset-4"
                >
                    {children}
                </Link>
            ) : (
                <span className="block font-medium">{children}</span>
            )}
            <span className="block text-xs text-muted-foreground">
                {detail}
            </span>
        </p>
    );
}

ShowReturn.layout = {
    breadcrumbs: [{ title: t('Resi'), href: index() }],
};
