import { Head, Link, router, usePage } from '@inertiajs/react';
import { Tags } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    formatCents,
    formatDate,
    formatDateTime,
    formatPieces,
} from '@/lib/format';
import { create as createLabels } from '@/routes/labels';
import { show as showCosts } from '@/routes/products/costs';
import { confirm, destroy, edit, index } from '@/routes/receipts';
import type { ReceiptDetail, ReceiptRow } from '@/types';

const piecesOf = (row: ReceiptRow) =>
    row.sizes.reduce((sum, { qty }) => sum + qty, 0);

const columns: Column<ReceiptRow>[] = [
    {
        key: 'name',
        header: 'Articolo',
        cell: (row) => (
            <RowLink
                href={showCosts(row.product_id)}
                label={row.name}
                detail={`${row.brand} · ${row.color}`}
                action="Costi di"
            />
        ),
    },
    {
        key: 'sizes',
        header: 'Taglie',
        cell: (row) => (
            <ul className="flex flex-wrap justify-end gap-1 md:justify-start">
                {row.sizes.map(({ size, qty }) => (
                    <li
                        key={size}
                        className="rounded-md border px-2 py-0.5 whitespace-nowrap tabular-nums"
                    >
                        <span className="text-muted-foreground">{size}</span> ×{' '}
                        {qty}
                    </li>
                ))}
            </ul>
        ),
    },
    {
        key: 'total',
        header: 'Totale',
        numeric: true,
        cell: (row) => (
            <span className="whitespace-nowrap">
                {formatCents(piecesOf(row) * row.unit_cost_cents)}
                <span className="block text-xs text-muted-foreground">
                    {piecesOf(row)} × {formatCents(row.unit_cost_cents)}
                </span>
            </span>
        ),
    },
];

type Props = {
    receipt: ReceiptDetail;
    rows: ReceiptRow[];
};

export default function ShowReceipt({ receipt, rows }: Props) {
    const { auth } = usePage().props;
    const canPrint = auth.user.permissions.includes('labels.print');
    const title = `Carico di ${receipt.supplier}`;
    const pieces = rows.reduce((sum, row) => sum + piecesOf(row), 0);
    const total = rows.reduce(
        (sum, row) => sum + piecesOf(row) * row.unit_cost_cents,
        0,
    );
    const details = [
        { label: 'Arrivo', value: formatDate(receipt.received_at) },
        { label: 'Sede', value: receipt.location },
        { label: 'Documento', value: receipt.document_no ?? '—' },
        { label: 'Registrato da', value: receipt.user },
        { label: 'Pezzi', value: pieces },
        { label: 'Totale senza IVA', value: formatCents(total) },
    ];

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        receipt.confirmed_at
                            ? `Confermato il ${formatDateTime(receipt.confirmed_at)}. Non si può più cambiare.`
                            : 'Controlla quantità e costi: dopo la conferma non si cambiano più.'
                    }
                    actions={
                        receipt.confirmed &&
                        canPrint && (
                            <Button asChild>
                                <Link
                                    href={createLabels({
                                        query: { carico: receipt.id },
                                    })}
                                >
                                    <Tags />
                                    Stampa etichette
                                </Link>
                            </Button>
                        )
                    }
                />
                {!receipt.confirmed && (
                    <DraftActions
                        receipt={receipt}
                        pieces={pieces}
                        total={total}
                    />
                )}
                <Badge variant={receipt.confirmed ? 'default' : 'secondary'}>
                    {receipt.confirmed
                        ? 'Confermato'
                        : 'Bozza: la merce non è ancora in giacenza'}
                </Badge>
                <dl className="grid grid-cols-2 gap-4 rounded-xl border bg-card p-4 md:grid-cols-3">
                    {details.map(({ label, value }) => (
                        <div key={label} className="min-w-0">
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="font-medium wrap-anywhere tabular-nums">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
                <DataTable
                    columns={columns}
                    rows={rows}
                    rowKey={(row) => row.id}
                    caption="Articoli del carico"
                />
            </div>
        </>
    );
}

function DraftActions({
    receipt,
    pieces,
    total,
}: {
    receipt: ReceiptDetail;
    pieces: number;
    total: number;
}) {
    const [processing, setProcessing] = useState(false);
    const progress = {
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    return (
        <div className="flex flex-col gap-2 sm:flex-row">
            <ConfirmDialog
                trigger={
                    <Button disabled={processing}>
                        {processing && <Spinner />}
                        Conferma carico
                    </Button>
                }
                title="Confermare il carico?"
                description={`${formatPieces(pieces)} in ${receipt.location}, ${formatCents(total)} senza IVA. Dopo la conferma il carico non si può più cambiare.`}
                confirmLabel="Conferma"
                onConfirm={() => router.post(confirm(receipt.id), {}, progress)}
            />
            <Button variant="outline" asChild>
                <Link href={edit(receipt.id)}>Modifica</Link>
            </Button>
            <ConfirmDialog
                trigger={
                    <Button variant="outline" disabled={processing}>
                        Elimina bozza
                    </Button>
                }
                title="Eliminare la bozza?"
                description="L'operazione non si può annullare."
                confirmLabel="Elimina"
                destructive
                onConfirm={() => router.delete(destroy(receipt.id), progress)}
            />
        </div>
    );
}

ShowReceipt.layout = {
    breadcrumbs: [{ title: 'Carichi', href: index() }],
};
