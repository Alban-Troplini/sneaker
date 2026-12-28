import { Head } from '@inertiajs/react';
import { PackagePlus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { ProductLinks } from '@/components/product-links';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { formatAverageCost, formatCents, formatDate } from '@/lib/format';
import { index } from '@/routes/products';
import { show as showReceipt } from '@/routes/receipts';
import type { CostChange, PaginationData, VariantCost } from '@/types';

type Props = {
    product: { id: number; name: string; brand: string };
    variants: VariantCost[];
    history: CostChange[];
    pagination: PaginationData;
};

const variantColumns: Column<VariantCost>[] = [
    {
        key: 'variant',
        header: 'Variante',
        cell: (variant) => (
            <span className="flex flex-wrap items-center gap-2">
                {variant.color} {variant.size}
                {!variant.active && (
                    <Badge variant="secondary">Disattivata</Badge>
                )}
            </span>
        ),
    },
    {
        key: 'stock',
        header: 'Pezzi in tutte le sedi',
        numeric: true,
        cell: (variant) => variant.stock,
    },
    {
        key: 'avg_cost',
        header: 'Costo medio',
        numeric: true,
        cell: (variant) =>
            variant.avg_cost === null
                ? '—'
                : formatAverageCost(variant.avg_cost),
    },
];

const historyColumns: Column<CostChange>[] = [
    {
        key: 'supplier',
        header: 'Carico',
        cell: (change) => (
            <RowLink
                href={showReceipt(change.receipt_id)}
                label={change.supplier}
                detail={formatDate(change.received_at)}
                action="Apri il carico di"
            />
        ),
    },
    {
        key: 'variant',
        header: 'Variante',
        cell: (change) => change.variant,
    },
    {
        key: 'qty',
        header: 'Pezzi',
        numeric: true,
        cell: (change) => change.qty,
    },
    {
        key: 'cost',
        header: 'Costo',
        numeric: true,
        cell: (change) => formatCents(change.unit_cost_cents),
    },
];

export default function ProductCosts({
    product,
    variants,
    history,
    pagination,
}: Props) {
    return (
        <>
            <Head title={`Costo medio di ${product.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={product.name}
                    description={`${product.brand} · Costi per pezzo, senza IVA`}
                    actions={
                        <ProductLinks productId={product.id} current="costs" />
                    }
                />
                {history.length > 0 ? (
                    <>
                        <section className="flex flex-col gap-3">
                            <h2 className="text-lg font-semibold">
                                Costo medio
                            </h2>
                            <DataTable
                                columns={variantColumns}
                                rows={variants}
                                rowKey={(variant) => variant.id}
                                caption="Costo medio"
                            />
                        </section>
                        <section className="flex flex-col gap-3">
                            <h2 className="text-lg font-semibold">
                                Storico dei costi
                            </h2>
                            <DataTable
                                columns={historyColumns}
                                rows={history}
                                rowKey={(change) => change.id}
                                caption="Storico dei costi"
                            />
                            <Pagination pagination={pagination} keepState />
                        </section>
                    </>
                ) : (
                    <EmptyState
                        icon={PackagePlus}
                        title="Nessun carico confermato"
                        description="Il costo medio si calcola quando confermi il primo carico di questo prodotto."
                    />
                )}
            </div>
        </>
    );
}

ProductCosts.layout = {
    breadcrumbs: [{ title: 'Prodotti', href: index() }],
};
