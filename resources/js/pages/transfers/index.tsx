import { Head, Link } from '@inertiajs/react';
import { ArrowLeftRight, Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/transfers';
import type { PaginationData, TransferListItem } from '@/types';

const columns: Column<TransferListItem>[] = [
    {
        key: 'route',
        header: 'Trasferimento',
        cell: (transfer) => (
            <RowLink
                href={show(transfer.id)}
                label={`${transfer.from} → ${transfer.to}`}
                action="Apri"
            />
        ),
    },
    {
        key: 'created_at',
        header: 'Data',
        cell: (transfer) => formatDateTime(transfer.created_at),
    },
    {
        key: 'user',
        header: 'Registrato da',
        cell: (transfer) => transfer.user,
    },
    {
        key: 'pieces',
        header: 'Pezzi',
        numeric: true,
        cell: (transfer) => transfer.pieces,
    },
];

type Props = {
    transfers: TransferListItem[];
    pagination: PaginationData;
};

export default function TransfersIndex({ transfers, pagination }: Props) {
    return (
        <>
            <Head title="Trasferimenti" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Trasferimenti"
                    description="La merce spostata da una sede all'altra."
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuovo trasferimento
                            </Link>
                        </Button>
                    }
                />
                {transfers.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={transfers}
                        rowKey={(transfer) => transfer.id}
                        caption="Trasferimenti"
                    />
                ) : (
                    <EmptyState
                        icon={ArrowLeftRight}
                        title="Nessun trasferimento"
                        description="Registra il primo spostamento, per esempio dal magazzino al negozio."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

TransfersIndex.layout = {
    breadcrumbs: [{ title: 'Trasferimenti', href: index() }],
};
