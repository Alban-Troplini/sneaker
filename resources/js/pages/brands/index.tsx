import { Head, Link } from '@inertiajs/react';
import { Plus, Tag } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/brands';
import type { Brand } from '@/types';

type Row = Brand & { products_count: number };

const columns: Column<Row>[] = [
    {
        key: 'name',
        header: 'Nome',
        cell: (brand) => <RowLink href={edit(brand.id)} label={brand.name} />,
    },
    {
        key: 'products',
        header: 'Prodotti',
        numeric: true,
        cell: (brand) => brand.products_count,
    },
];

export default function BrandsIndex({ brands }: { brands: Row[] }) {
    return (
        <>
            <Head title="Marche" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Marche"
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuova marca
                            </Link>
                        </Button>
                    }
                />
                {brands.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={brands}
                        rowKey={(brand) => brand.id}
                        caption="Marche"
                    />
                ) : (
                    <EmptyState
                        icon={Tag}
                        title="Nessuna marca"
                        description="Ogni prodotto ha una marca: crea la prima per iniziare il catalogo."
                    />
                )}
            </div>
        </>
    );
}

BrandsIndex.layout = {
    breadcrumbs: [{ title: 'Marche', href: index() }],
};
