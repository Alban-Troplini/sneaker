import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatPaper, printerTypes } from '@/lib/printing';
import { create, edit, index } from '@/routes/printers';
import type { Printer } from '@/types';

const columns: Column<Printer>[] = [
    {
        key: 'name',
        header: 'Nome',
        cell: (printer) => (
            <RowLink
                href={edit(printer.id)}
                label={printer.name}
                detail={printer.system_name ?? undefined}
            />
        ),
    },
    { key: 'id', header: 'Numero', cell: (printer) => printer.id },
    {
        key: 'type',
        header: 'Stampa',
        cell: (printer) => printerTypes[printer.type],
    },
    {
        key: 'paper',
        header: 'Carta',
        cell: (printer) => (
            <span className="lg:whitespace-nowrap">{formatPaper(printer)}</span>
        ),
    },
    {
        key: 'active',
        header: 'Stato',
        cell: (printer) => (
            <Badge variant={printer.active ? 'default' : 'secondary'}>
                {printer.active ? 'Attiva' : 'Disattivata'}
            </Badge>
        ),
    },
];

export default function PrintersIndex({ printers }: { printers: Printer[] }) {
    return (
        <>
            <Head title="Stampanti" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Stampanti"
                    description="Il numero apre il nome dei file da stampare: il servizio di stampa riconosce la stampante da lì."
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuova stampante
                            </Link>
                        </Button>
                    }
                />
                <DataTable
                    columns={columns}
                    rows={printers}
                    rowKey={(printer) => printer.id}
                    caption="Stampanti"
                />
            </div>
        </>
    );
}

PrintersIndex.layout = {
    breadcrumbs: [{ title: 'Stampanti', href: index() }],
};
