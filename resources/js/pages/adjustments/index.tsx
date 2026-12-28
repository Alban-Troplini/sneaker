import { Head, Link } from '@inertiajs/react';
import { Diff, Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { VariantName } from '@/components/variant-name';
import { formatDateTime } from '@/lib/format';
import { formatDifference } from '@/lib/stock';
import { create, index } from '@/routes/adjustments';
import type { Adjustment, PaginationData } from '@/types';

const columns: Column<Adjustment>[] = [
    {
        key: 'name',
        header: 'Articolo',
        cell: (row) => <VariantName variant={row} withSize />,
    },
    {
        key: 'qty',
        header: 'Pezzi e sede',
        numeric: true,
        cell: (row) => (
            <>
                <span className="font-medium">{formatDifference(row.qty)}</span>
                <span className="block text-xs text-muted-foreground">
                    {row.location}
                </span>
            </>
        ),
    },
    {
        key: 'motive',
        header: 'Motivo',
        cell: (row) => <span className="wrap-break-word">{row.motive}</span>,
    },
    {
        key: 'created_at',
        header: 'Registrata',
        cell: (row) => (
            <>
                {formatDateTime(row.created_at)}
                <span className="block text-xs text-muted-foreground">
                    {row.user}
                </span>
            </>
        ),
    },
];

type Props = {
    adjustments: Adjustment[];
    pagination: PaginationData;
};

export default function AdjustmentsIndex({ adjustments, pagination }: Props) {
    return (
        <>
            <Head title="Rettifiche" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Rettifiche"
                    description="Le correzioni delle giacenze, fatte a mano o nate da un inventario."
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuova rettifica
                            </Link>
                        </Button>
                    }
                />
                {adjustments.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={adjustments}
                        rowKey={(row) => row.id}
                        caption="Rettifiche"
                    />
                ) : (
                    <EmptyState
                        icon={Diff}
                        title="Nessuna rettifica"
                        description="Serve quando i pezzi veri non sono quelli che risultano, per esempio dopo un furto o un errore in un carico."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

AdjustmentsIndex.layout = {
    breadcrumbs: [{ title: 'Rettifiche', href: index() }],
};
