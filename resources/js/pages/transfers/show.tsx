import { Head } from '@inertiajs/react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { VariantName } from '@/components/variant-name';
import { formatDateTime, formatPieces } from '@/lib/format';
import { index } from '@/routes/transfers';
import type { TransferRow, TransferSummary } from '@/types';

const columns: Column<TransferRow>[] = [
    {
        key: 'name',
        header: 'Articolo',
        cell: (row) => <VariantName variant={row} />,
    },
    { key: 'size', header: 'Taglia', cell: (row) => row.size },
    { key: 'qty', header: 'Pezzi', numeric: true, cell: (row) => row.qty },
];

type Props = {
    transfer: TransferSummary;
    rows: TransferRow[];
};

export default function ShowTransfer({ transfer, rows }: Props) {
    const title = `${transfer.from} → ${transfer.to}`;
    const pieces = rows.reduce((sum, { qty }) => sum + qty, 0);

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={`${formatPieces(pieces)}, ${formatDateTime(transfer.created_at)}, registrato da ${transfer.user}.`}
                />
                <DataTable
                    columns={columns}
                    rows={rows}
                    rowKey={(row) => row.id}
                    caption="Articoli trasferiti"
                />
                <p className="text-sm text-muted-foreground">
                    Un trasferimento non si modifica: se c'è un errore, registra
                    quello contrario.
                </p>
            </div>
        </>
    );
}

ShowTransfer.layout = {
    breadcrumbs: [{ title: 'Trasferimenti', href: index() }],
};
