import { Head } from '@inertiajs/react';
import { PackageCheck } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RowLink } from '@/components/row-link';
import { count } from '@/lib/reports';
import { show } from '@/routes/articles';
import { index } from '@/routes/low-stock';
import type { PaginationData, VariantLabel } from '@/types';

type LowVariant = VariantLabel & {
    id: number;
    code: string;
    shop: number;
    warehouse: number;
    threshold: number;
};

type Props = {
    variants: LowVariant[];
    pagination: PaginationData;
    /** Vuoto se nessun articolo ha una soglia. */
    counts: { low: number; out: number } | null;
};

const columns: Column<LowVariant>[] = [
    {
        key: 'article',
        header: 'Articolo',
        cell: (variant) => (
            <RowLink
                href={show(variant.code)}
                label={`${variant.brand} ${variant.name}`}
                detail={`${variant.color}, ${variant.size}`}
                action="Giacenza di"
            />
        ),
    },
    {
        key: 'shop',
        header: 'In negozio',
        numeric: true,
        cell: ({ shop }) => <span className="font-semibold">{shop}</span>,
    },
    {
        key: 'threshold',
        header: 'Soglia',
        numeric: true,
        cell: ({ threshold }) => threshold,
    },
    {
        key: 'warehouse',
        header: 'In magazzino',
        numeric: true,
        cell: ({ warehouse }) => warehouse,
    },
];

export default function LowStockIndex({ variants, pagination, counts }: Props) {
    return (
        <>
            <Head title="Sotto scorta" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Sotto scorta"
                    description="Le taglie che in negozio hanno meno pezzi della soglia. La soglia si cambia nella categoria o nel prodotto."
                />
                {counts && variants.length > 0 ? (
                    <>
                        <p className="text-sm">
                            {count(counts.low, 'taglia', 'taglie')}, di cui{' '}
                            {counts.out} senza pezzi in negozio.
                        </p>
                        <DataTable
                            columns={columns}
                            rows={variants}
                            rowKey={({ id }) => id}
                            caption="Articoli sotto scorta"
                        />
                        <Pagination pagination={pagination} />
                    </>
                ) : (
                    <EmptyState
                        icon={PackageCheck}
                        title={
                            counts
                                ? 'Nessun articolo sotto scorta'
                                : 'Nessuna soglia impostata'
                        }
                        description={
                            counts
                                ? undefined
                                : 'Scrivila in una categoria: vale per tutti i suoi prodotti.'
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
