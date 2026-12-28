import { Head, Link } from '@inertiajs/react';
import { PackagePlus, Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCents, formatDate, formatPieces } from '@/lib/format';
import { create, index, show } from '@/routes/receipts';
import type { PaginationData, ReceiptListItem } from '@/types';

const columns: Column<ReceiptListItem>[] = [
    {
        key: 'supplier',
        header: 'Fornitore',
        cell: (receipt) => (
            <RowLink
                href={show(receipt.id)}
                label={receipt.supplier}
                detail={
                    receipt.document_no
                        ? `Documento ${receipt.document_no}`
                        : undefined
                }
                action="Apri il carico di"
            />
        ),
    },
    {
        key: 'received_at',
        header: 'Arrivo',
        cell: (receipt) => (
            <>
                {formatDate(receipt.received_at)}
                <span className="block text-xs text-muted-foreground">
                    {receipt.location}
                </span>
            </>
        ),
    },
    {
        key: 'status',
        header: 'Stato',
        cell: (receipt) => (
            <Badge variant={receipt.confirmed ? 'default' : 'secondary'}>
                {receipt.confirmed ? 'Confermato' : 'Bozza'}
            </Badge>
        ),
    },
    {
        key: 'total',
        header: 'Totale senza IVA',
        numeric: true,
        cell: (receipt) => (
            <>
                {formatCents(receipt.total_cents)}
                <span className="block text-xs text-muted-foreground">
                    {formatPieces(receipt.pieces)}
                </span>
            </>
        ),
    },
];

type Props = {
    receipts: ReceiptListItem[];
    pagination: PaginationData;
};

export default function ReceiptsIndex({ receipts, pagination }: Props) {
    return (
        <>
            <Head title="Carichi" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Carichi"
                    description="La merce entra in giacenza solo quando confermi il carico."
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuovo carico
                            </Link>
                        </Button>
                    }
                />
                {receipts.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={receipts}
                        rowKey={(receipt) => receipt.id}
                        caption="Carichi"
                    />
                ) : (
                    <EmptyState
                        icon={PackagePlus}
                        title="Nessun carico"
                        description="Registra il primo arrivo di merce da un fornitore."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

ReceiptsIndex.layout = {
    breadcrumbs: [{ title: 'Carichi', href: index() }],
};
