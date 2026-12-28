import { Head, Link } from '@inertiajs/react';
import { Plus, Truck } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/suppliers';
import type { SupplierSummary } from '@/types';

const columns: Column<SupplierSummary>[] = [
    {
        key: 'name',
        header: 'Nome',
        cell: (supplier) => (
            <RowLink href={edit(supplier.id)} label={supplier.name} />
        ),
    },
    {
        key: 'phone',
        header: 'Telefono',
        cell: (supplier) => supplier.phone ?? '—',
    },
    {
        key: 'active',
        header: 'Stato',
        cell: (supplier) => (
            <Badge variant={supplier.active ? 'default' : 'secondary'}>
                {supplier.active ? 'Attivo' : 'Disattivato'}
            </Badge>
        ),
    },
    {
        key: 'products',
        header: 'Prodotti',
        numeric: true,
        cell: (supplier) => supplier.products_count,
    },
];

export default function SuppliersIndex({
    suppliers,
}: {
    suppliers: SupplierSummary[];
}) {
    return (
        <>
            <Head title="Fornitori" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Fornitori"
                    description="I costi si scrivono nella scheda di ogni prodotto, in Fornitori e costi."
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuovo fornitore
                            </Link>
                        </Button>
                    }
                />
                {suppliers.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={suppliers}
                        rowKey={(supplier) => supplier.id}
                        caption="Fornitori"
                    />
                ) : (
                    <EmptyState
                        icon={Truck}
                        title="Nessun fornitore"
                        description="Crea il primo, poi collegalo ai prodotti con il suo costo."
                    />
                )}
            </div>
        </>
    );
}

SuppliersIndex.layout = {
    breadcrumbs: [{ title: 'Fornitori', href: index() }],
};
