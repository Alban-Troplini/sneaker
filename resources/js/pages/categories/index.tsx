import { Head, Link } from '@inertiajs/react';
import { FolderTree, Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/categories';

type Row = {
    id: number;
    path: string;
    size_system: string;
    products_count: number;
    /** Vuota se né questa né quelle di sopra ne hanno una. */
    min_stock: number | null;
};

const columns: Column<Row>[] = [
    {
        key: 'path',
        header: 'Categoria',
        cell: (category) => (
            <RowLink href={edit(category.id)} label={category.path} />
        ),
    },
    {
        key: 'sizes',
        header: 'Taglie',
        cell: (category) => category.size_system,
    },
    {
        key: 'products',
        header: 'Prodotti',
        numeric: true,
        cell: (category) => category.products_count,
    },
    {
        key: 'min_stock',
        header: 'Soglia scorta',
        numeric: true,
        cell: (category) => category.min_stock || 'Nessuna',
    },
];

export default function CategoriesIndex({ categories }: { categories: Row[] }) {
    return (
        <>
            <Head title="Categorie" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Categorie"
                    description="La categoria decide le taglie dei suoi prodotti"
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuova categoria
                            </Link>
                        </Button>
                    }
                />
                {categories.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={categories}
                        rowKey={(category) => category.id}
                        caption="Categorie"
                    />
                ) : (
                    <EmptyState
                        icon={FolderTree}
                        title="Nessuna categoria"
                        description="Parti da quelle grandi, per esempio Scarpe e Maglie. Le sottocategorie si aggiungono quando servono."
                    />
                )}
            </div>
        </>
    );
}

CategoriesIndex.layout = {
    breadcrumbs: [{ title: 'Categorie', href: index() }],
};
