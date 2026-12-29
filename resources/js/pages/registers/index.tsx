import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/registers';
import type { RegisterListItem, RegisterPrinter } from '@/types';

function printerName(printer: RegisterPrinter | null): string {
    if (printer === null) {
        return 'Nessuna';
    }

    return printer.active ? printer.name : `${printer.name} (disattivata)`;
}

const columns: Column<RegisterListItem>[] = [
    {
        key: 'name',
        header: 'Nome',
        cell: (register) => (
            <RowLink href={edit(register.id)} label={register.name} />
        ),
    },
    {
        key: 'receipts',
        header: 'Ricevute',
        cell: (register) => printerName(register.receipt_printer),
    },
    {
        key: 'invoices',
        header: 'Fatture',
        cell: (register) => printerName(register.invoice_printer),
    },
    {
        key: 'active',
        header: 'Stato',
        cell: (register) => (
            <Badge variant={register.active ? 'default' : 'secondary'}>
                {register.active ? 'Attiva' : 'Disattivata'}
            </Badge>
        ),
    },
];

export default function RegistersIndex({
    registers,
}: {
    registers: RegisterListItem[];
}) {
    return (
        <>
            <Head title="Casse" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Casse"
                    description="Ogni cassa ha il suo carrello e le sue stampanti."
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuova cassa
                            </Link>
                        </Button>
                    }
                />
                <DataTable
                    columns={columns}
                    rows={registers}
                    rowKey={(register) => register.id}
                    caption="Casse"
                />
            </div>
        </>
    );
}

RegistersIndex.layout = {
    breadcrumbs: [{ title: 'Casse', href: index() }],
};
