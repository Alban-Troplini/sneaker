import { Head } from '@inertiajs/react';
import { Wallet } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { formatCents, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/closings';
import type { Closing, PaginationData } from '@/types';

const columns: Column<Closing>[] = [
    {
        key: 'register',
        header: 'Cassa',
        cell: (closing) => (
            <>
                <span className="block font-medium wrap-anywhere">
                    {closing.register}
                </span>
                <span className="block text-sm font-normal wrap-anywhere">
                    Chiusa {formatDateTime(closing.closed_at)},{' '}
                    {closing.closed_by}
                </span>
                <span className="block text-xs font-normal wrap-anywhere text-muted-foreground">
                    Aperta {formatDateTime(closing.opened_at)},{' '}
                    {closing.opened_by}
                </span>
            </>
        ),
    },
    {
        key: 'expected',
        header: 'Attesi',
        numeric: true,
        cell: (closing) => (
            <>
                <span className="whitespace-nowrap">
                    {formatCents(closing.expected_cents)}
                </span>
                <span className="block text-xs text-muted-foreground">
                    fondo {formatCents(closing.opening_cents)}
                </span>
            </>
        ),
    },
    {
        key: 'counted',
        header: 'Contati',
        numeric: true,
        cell: (closing) => (
            <span className="whitespace-nowrap">
                {formatCents(closing.counted_cents)}
            </span>
        ),
    },
    {
        key: 'difference',
        header: 'Differenza',
        numeric: true,
        cell: (closing) => (
            <Difference
                cents={closing.counted_cents - closing.expected_cents}
            />
        ),
    },
];

type Props = {
    closings: Closing[];
    pagination: PaginationData;
};

export default function ClosingsIndex({ closings, pagination }: Props) {
    return (
        <>
            <Head title="Chiusure di cassa" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Chiusure di cassa"
                    description="Attesi = fondo iniziale più contanti incassati. Una chiusura non si modifica."
                />
                {closings.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={closings}
                        rowKey={(closing) => closing.id}
                        caption="Chiusure di cassa"
                    />
                ) : (
                    <EmptyState
                        icon={Wallet}
                        title="Nessuna chiusura"
                        description="Le casse si aprono e si chiudono dalla pagina Cassa."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

function Difference({ cents }: { cents: number }) {
    return (
        <span
            className={cn(
                'rounded-md px-2 py-1 font-semibold whitespace-nowrap',
                cents === 0
                    ? 'bg-success text-success-foreground'
                    : 'bg-warning text-warning-foreground',
            )}
        >
            {cents > 0 && '+'}
            {formatCents(cents)}
        </span>
    );
}

ClosingsIndex.layout = {
    breadcrumbs: [{ title: 'Chiusure di cassa', href: index() }],
};
