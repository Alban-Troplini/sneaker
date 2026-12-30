import { Head } from '@inertiajs/react';
import { PackageCheck } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { show } from '@/routes/articles';
import { index } from '@/routes/low-stock';
import type { PaginationData, VariantLabel } from '@/types';

type Level = VariantLabel & {
    id: number;
    code: string;
    location: string;
    qty: number;
    min_qty: number;
};

type Props = {
    levels: Level[];
    pagination: PaginationData;
    /** Falso se nessun articolo ha una soglia. */
    has_thresholds: boolean;
};

const columns: Column<Level>[] = [
    {
        key: 'article',
        header: 'Articolo',
        cell: (level) => (
            <RowLink
                href={show(level.code)}
                label={`${level.brand} ${level.name}`}
                detail={`${level.color}, ${level.size}`}
                action="Giacenza di"
            />
        ),
    },
    { key: 'location', header: 'Sede', cell: ({ location }) => location },
    {
        key: 'qty',
        header: 'Pezzi',
        numeric: true,
        cell: ({ qty }) => <span className="font-semibold">{qty}</span>,
    },
    {
        key: 'min',
        header: 'Soglia',
        numeric: true,
        cell: ({ min_qty: min }) => min,
    },
];

export default function LowStockIndex({
    levels,
    pagination,
    has_thresholds: hasThresholds,
}: Props) {
    return (
        <>
            <Head title="Sotto scorta" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Sotto scorta"
                    description="Gli articoli di cui in una sede restano meno pezzi della soglia."
                />
                {levels.length > 0 ? (
                    <>
                        <DataTable
                            columns={columns}
                            rows={levels}
                            rowKey={({ id }) => id}
                            caption="Articoli sotto scorta"
                        />
                        <Pagination pagination={pagination} />
                    </>
                ) : (
                    <EmptyState
                        icon={PackageCheck}
                        title={
                            hasThresholds
                                ? 'Nessun articolo sotto scorta'
                                : 'Nessuna soglia impostata'
                        }
                        description={
                            hasThresholds
                                ? undefined
                                : 'Senza una soglia un articolo non è mai sotto scorta, neppure a zero.'
                        }
                    />
                )}
            </div>
        </>
    );
}

LowStockIndex.layout = {
    breadcrumbs: [{ title: 'Sotto scorta', href: index() }],
};
