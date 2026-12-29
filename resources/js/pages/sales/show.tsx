import { Head, router, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { AmountRow } from '@/components/till-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { VariantName } from '@/components/variant-name';
import { formatCents, formatDateTime } from '@/lib/format';
import { paymentNames } from '@/lib/payments';
import { index, reprint } from '@/routes/sales';
import type { SaleDetail, SaleLine } from '@/types';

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

export default function ShowSale({ sale }: { sale: SaleDetail }) {
    const { auth } = usePage().props;
    const [printing, setPrinting] = useState(false);

    return (
        <>
            <Head title={sale.code} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={sale.code}
                    description={`${formatDateTime(sale.sold_at)}, ${sale.register}, venduta da ${sale.user}.`}
                    actions={
                        auth.user.permissions.includes('documents.issue') && (
                            <Button
                                size="lg"
                                disabled={printing}
                                onClick={() =>
                                    router.post(
                                        reprint(sale.id),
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
                                Ristampa ricevuta
                            </Button>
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
