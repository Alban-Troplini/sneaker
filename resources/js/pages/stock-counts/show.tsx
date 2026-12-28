import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { StockItemsField } from '@/components/stock-items-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { VariantName } from '@/components/variant-name';
import { useStockItems } from '@/hooks/use-stock-items';
import { formatDateTime } from '@/lib/format';
import { formatDifference } from '@/lib/stock';
import { confirm, destroy, index, update, zero } from '@/routes/stock-counts';
import type {
    StockCountLine,
    StockCountSummary,
    UncountedVariant,
} from '@/types';

const differenceOf = (line: StockCountLine) => line.counted - line.expected;

const formatSizes = (total: number) =>
    total === 1 ? '1 taglia' : `${total} taglie`;

const lineColumns: Column<StockCountLine>[] = [
    {
        key: 'name',
        header: 'Articolo',
        cell: (line) => <VariantName variant={line} withSize />,
    },
    {
        key: 'counted',
        header: 'Contati',
        numeric: true,
        cell: (line) => (
            <>
                {line.counted}
                <span className="block text-xs text-muted-foreground">
                    risultavano {line.expected}
                </span>
            </>
        ),
    },
    {
        key: 'difference',
        header: 'Differenza',
        numeric: true,
        cell: (line) => (
            <span className="font-medium">
                {formatDifference(differenceOf(line))}
            </span>
        ),
    },
];

/** Quando la merce si è mossa dopo la conta, il risultato non è il numero contato. */
const resultColumn: Column<StockCountLine> = {
    key: 'result',
    header: 'Nuova giacenza',
    numeric: true,
    cell: (line) => {
        const current = line.current ?? 0;

        return (
            <>
                {current + differenceOf(line)}
                {current !== line.expected && (
                    <span className="block text-xs text-muted-foreground">
                        mosso dopo la conta: ora {current}
                    </span>
                )}
            </>
        );
    },
};

type Props = {
    count: StockCountSummary;
    lines: StockCountLine[];
    uncounted: UncountedVariant[];
    uncounted_total: number;
};

export default function ShowStockCount({
    count,
    lines,
    uncounted,
    uncounted_total: uncountedTotal,
}: Props) {
    const stock = useStockItems(
        (variantId) =>
            lines
                .find((line) => line.variant_id === variantId)
                ?.counted.toString() ?? '',
    );
    const title = `Inventario di ${count.location}`;
    const different = lines.filter((line) => differenceOf(line) !== 0);
    const equal = lines.filter((line) => differenceOf(line) === 0);
    const columns = count.confirmed
        ? lineColumns
        : [...lineColumns, resultColumn];

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        count.closed_at
                            ? `Confermato il ${formatDateTime(count.closed_at)}. Non si può più cambiare.`
                            : `Aperto il ${formatDateTime(count.created_at)} da ${count.user}. Le giacenze cambiano solo con la conferma.`
                    }
                />
                <Badge variant={count.confirmed ? 'default' : 'secondary'}>
                    {count.confirmed ? 'Confermato' : 'Aperto'}
                </Badge>
                {!count.confirmed && <CountForm count={count} stock={stock} />}
                <section className="flex flex-col gap-3">
                    <h2 className="text-lg font-semibold">
                        Differenze ({different.length})
                    </h2>
                    {different.length > 0 ? (
                        <DataTable
                            columns={columns}
                            rows={different}
                            rowKey={(line) => line.variant_id}
                            caption="Taglie con una differenza"
                        />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {lines.length > 0
                                ? 'Nessuna differenza: i pezzi contati sono quelli che risultavano.'
                                : 'Qui compaiono le differenze, appena salvi la prima conta.'}
                        </p>
                    )}
                </section>
                {equal.length > 0 && (
                    <details className="rounded-xl border bg-card p-4">
                        <summary className="min-h-11 cursor-pointer content-center font-medium">
                            Contate senza differenze: {equal.length}
                        </summary>
                        <div className="pt-3">
                            <DataTable
                                columns={columns}
                                rows={equal}
                                rowKey={(line) => line.variant_id}
                                caption="Taglie senza differenze"
                            />
                        </div>
                    </details>
                )}
                {uncountedTotal > 0 && (
                    <Uncounted
                        count={count}
                        rows={uncounted}
                        total={uncountedTotal}
                    />
                )}
                {!count.confirmed && (
                    <CountActions
                        count={count}
                        counted={lines.length}
                        different={different.length}
                        uncounted={uncountedTotal}
                        unsaved={stock.quantities.length > 0}
                    />
                )}
            </div>
        </>
    );
}

/** I pezzi contati si salvano poco alla volta, per esempio uno scaffale. */
function CountForm({
    count,
    stock,
}: {
    count: StockCountSummary;
    stock: ReturnType<typeof useStockItems>;
}) {
    const { errors, processing, submit, transform } = useForm({});

    const save = (event: FormEvent) => {
        event.preventDefault();
        transform(() => ({ quantities: stock.quantities }));
        submit(update(count.id), {
            preserveScroll: true,
            onSuccess: stock.clear,
        });
    };

    return (
        <form onSubmit={save} className="flex flex-col gap-4" noValidate>
            <p className="max-w-2xl text-sm text-muted-foreground">
                Scrivi quanti pezzi trovi: 0 se non ce ne sono, vuoto se non hai
                contato. Con il lettore, ogni lettura aggiunge un pezzo. Salva
                appena hai finito uno scaffale: da quel momento la merce può
                muoversi e la differenza resta giusta.
            </p>
            <StockItemsField stock={stock} errors={errors} />
            {stock.items.length > 0 && (
                <div className="flex flex-col sm:flex-row">
                    <Button
                        type="submit"
                        disabled={processing || stock.quantities.length === 0}
                    >
                        {processing && <Spinner />}
                        Salva conta
                    </Button>
                </div>
            )}
        </form>
    );
}

function Uncounted({
    count,
    rows,
    total,
}: {
    count: StockCountSummary;
    rows: UncountedVariant[];
    total: number;
}) {
    const [processing, setProcessing] = useState(false);
    const setZero = (data: { variant_id?: number }) => {
        router.post(zero(count.id), data, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });
    };

    const columns: Column<UncountedVariant>[] = [
        {
            key: 'name',
            header: 'Articolo',
            cell: (row) => <VariantName variant={row} />,
        },
        { key: 'size', header: 'Taglia', cell: (row) => row.size },
        {
            key: 'expected',
            header: 'Risultano',
            numeric: true,
            cell: (row) => row.expected,
        },
        {
            key: 'zero',
            header: 'Non ci sono?',
            numeric: true,
            cell: (row) => (
                <Button
                    variant="outline"
                    disabled={processing}
                    aria-label={`Segna 0 per ${row.name} ${row.color} ${row.size}`}
                    onClick={() => setZero({ variant_id: row.variant_id })}
                >
                    Segna 0
                </Button>
            ),
        },
    ];

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div className="space-y-1">
                    <h2 className="text-lg font-semibold">
                        Non contate ({total})
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Alla conferma restano come sono.
                        {total > rows.length &&
                            ` Qui vedi le prime ${rows.length}.`}
                    </p>
                </div>
                <ConfirmDialog
                    trigger={
                        <Button variant="outline" disabled={processing}>
                            Segna 0 a tutte
                        </Button>
                    }
                    title="Segnare 0 a tutte le taglie non contate?"
                    description={`${formatSizes(total)}: per ognuna la conferma toglierà tutti i pezzi che risultano in ${count.location}. Fallo solo se hai contato tutta la sede.`}
                    confirmLabel="Segna 0"
                    destructive
                    onConfirm={() => setZero({})}
                />
            </div>
            <DataTable
                columns={columns}
                rows={rows}
                rowKey={(row) => row.variant_id}
                caption="Taglie non contate"
            />
        </section>
    );
}

function CountActions({
    count,
    counted,
    different,
    uncounted,
    unsaved,
}: {
    count: StockCountSummary;
    counted: number;
    different: number;
    uncounted: number;
    unsaved: boolean;
}) {
    const [processing, setProcessing] = useState(false);
    const progress = {
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    return (
        <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
            <ConfirmDialog
                trigger={
                    <Button disabled={processing || unsaved || counted === 0}>
                        {processing && <Spinner />}
                        Conferma inventario
                    </Button>
                }
                title="Confermare l'inventario?"
                description={`Contate: ${formatSizes(counted)}. Da correggere: ${different}. Non contate, che restano come sono: ${uncounted}. Dopo la conferma non si può più cambiare.`}
                confirmLabel="Conferma"
                onConfirm={() => router.post(confirm(count.id), {}, progress)}
            />
            <ConfirmDialog
                trigger={
                    <Button variant="outline" disabled={processing}>
                        Elimina inventario
                    </Button>
                }
                title="Eliminare l'inventario?"
                description="Si perdono le conte salvate. Le giacenze non cambiano."
                confirmLabel="Elimina"
                destructive
                onConfirm={() => router.delete(destroy(count.id), progress)}
            />
            {unsaved && (
                <p className="text-sm text-muted-foreground">
                    Prima di confermare salva la conta, oppure togli gli
                    articoli dal modulo.
                </p>
            )}
        </div>
    );
}

ShowStockCount.layout = {
    breadcrumbs: [{ title: 'Inventari', href: index() }],
};
