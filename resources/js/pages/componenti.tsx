import { Head } from '@inertiajs/react';
import { PackageOpen, Plus } from 'lucide-react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/confirm-dialog';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatCents } from '@/lib/format';

type Sample = {
    id: number;
    name: string;
    size: string;
    shop: number;
    warehouse: number;
    priceCents: number;
};

const samples: Sample[] = [
    {
        id: 1,
        name: 'Runner X nero/bianco',
        size: 'EU 42',
        shop: 3,
        warehouse: 8,
        priceCents: 12990,
    },
    {
        id: 2,
        name: 'Maglia Basic blu',
        size: 'L',
        shop: 0,
        warehouse: 5,
        priceCents: 2490,
    },
];

const columns: Column<Sample>[] = [
    { key: 'name', header: 'Articolo', cell: (row) => row.name },
    { key: 'size', header: 'Taglia', cell: (row) => row.size },
    {
        key: 'shop',
        header: 'Negozio',
        numeric: true,
        cell: (row) =>
            row.shop > 0 ? (
                row.shop
            ) : (
                <Badge variant="secondary">Esaurito</Badge>
            ),
    },
    {
        key: 'warehouse',
        header: 'Magazzino',
        numeric: true,
        cell: (row) => row.warehouse,
    },
    {
        key: 'price',
        header: 'Prezzo',
        numeric: true,
        cell: (row) => formatCents(row.priceCents),
    },
];

/** Galleria di sviluppo: mostra i componenti comuni con dati di esempio. */
export default function Componenti() {
    return (
        <>
            <Head title="Componenti" />
            <main className="mx-auto flex max-w-5xl flex-col gap-8 p-4 md:p-6">
                <PageHeader
                    title="Componenti comuni"
                    description="Dati di esempio, visibili solo in sviluppo"
                    actions={
                        <>
                            <ConfirmDialog
                                trigger={
                                    <Button variant="outline">Elimina</Button>
                                }
                                title="Eliminare l'articolo?"
                                description="L'operazione non si può annullare."
                                confirmLabel="Elimina"
                                destructive
                                onConfirm={() =>
                                    toast.success('Conferma ricevuta')
                                }
                            />
                            <Button
                                onClick={() => toast.success('Avviso di prova')}
                            >
                                <Plus />
                                Nuovo articolo
                            </Button>
                        </>
                    }
                />

                <DataTable
                    columns={columns}
                    rows={samples}
                    rowKey={(row) => row.id}
                    caption="Articoli di esempio"
                />

                <div className="grid gap-4 md:grid-cols-2">
                    <FormField
                        id="nome"
                        label="Nome del modello"
                        hint="Come appare sull'etichetta"
                    >
                        <Input id="nome" />
                    </FormField>
                    <FormField
                        id="prezzo"
                        label="Prezzo"
                        error="Il campo prezzo è obbligatorio."
                    >
                        <Input id="prezzo" inputMode="decimal" aria-invalid />
                    </FormField>
                </div>

                <EmptyState
                    icon={PackageOpen}
                    title="Nessun carico registrato"
                    description="Registra il primo arrivo di merce per vedere le giacenze."
                />
            </main>
        </>
    );
}
