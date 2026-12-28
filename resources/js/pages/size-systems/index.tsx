import { Head, Link } from '@inertiajs/react';
import { Plus, Ruler } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/size-systems';
import type { SizeSystem } from '@/types';

type Row = SizeSystem & { categories_count: number };

const columns: Column<Row>[] = [
    {
        key: 'name',
        header: 'Nome',
        cell: (system) => (
            <RowLink href={edit(system.id)} label={system.name} />
        ),
    },
    { key: 'sizes', header: 'Taglie', cell: summary },
    {
        key: 'categories',
        header: 'Categorie',
        numeric: true,
        cell: (system) => system.categories_count,
    },
];

/** "XS, S, M" se sono poche, altrimenti "da 16 a 50 (35)". */
function summary({ sizes }: Row): string {
    if (sizes.length <= 6) {
        return sizes.join(', ');
    }

    return `da ${sizes[0]} a ${sizes[sizes.length - 1]} (${sizes.length})`;
}

export default function SizeSystemsIndex({
    sizeSystems,
}: {
    sizeSystems: Row[];
}) {
    return (
        <>
            <Head title="Taglie" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Taglie"
                    description="Gli elenchi di taglie da assegnare alle categorie"
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuovo elenco
                            </Link>
                        </Button>
                    }
                />
                {sizeSystems.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={sizeSystems}
                        rowKey={(system) => system.id}
                        caption="Taglie"
                    />
                ) : (
                    <EmptyState icon={Ruler} title="Nessun elenco di taglie" />
                )}
            </div>
        </>
    );
}

SizeSystemsIndex.layout = {
    breadcrumbs: [{ title: 'Taglie', href: index() }],
};
