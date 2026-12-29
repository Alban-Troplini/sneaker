import { useState } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCents, formatDate, formatDateTime } from '@/lib/format';
import type { PreviewRow, PromotionPreview as Preview } from '@/types';

/** Quante righe mostrare per volta. */
const STEP = 20;

const columns: Column<PreviewRow>[] = [
    {
        key: 'name',
        header: 'Articolo',
        cell: (row) => (
            <span className="block min-w-24">
                <span className="block font-medium wrap-anywhere">
                    {row.name}
                </span>
                <span className="block text-xs font-normal wrap-anywhere text-muted-foreground">
                    {row.brand}
                    {row.variant && ` · solo ${row.variant}`}
                </span>
                <Notes row={row} />
            </span>
        ),
    },
    {
        key: 'list',
        header: 'Prezzo pieno',
        numeric: true,
        cell: (row) => formatCents(row.list_price_cents),
    },
    {
        key: 'price',
        header: 'Scontato',
        numeric: true,
        cell: (row) => (
            <span className="font-semibold">
                {formatCents(row.price_cents)}
            </span>
        ),
    },
    {
        key: 'lowest',
        header: 'Minimo 30 giorni prima',
        numeric: true,
        cell: (row) =>
            row.lowest === null ? (
                'Non era in vendita'
            ) : (
                <>
                    {formatCents(row.lowest.cents)}
                    {row.lowest.since && (
                        <span className="block text-xs text-muted-foreground">
                            in vendita dal {formatDate(row.lowest.since)}
                        </span>
                    )}
                </>
            ),
    },
];

/** Gli avvisi di un articolo: non impediscono di salvare. */
function Notes({ row }: { row: PreviewRow }) {
    const same = row.price_cents === row.list_price_cents;

    return (
        <span className="mt-1 flex flex-col items-start gap-1 empty:hidden">
            {same && (
                <Badge variant="outline" className={note}>
                    Nessuno sconto: costa già così o meno
                </Badge>
            )}
            {row.better && (
                <Badge variant="outline" className={note}>
                    {row.better.name} è più conveniente:{' '}
                    {formatCents(row.better.price_cents)}, dal{' '}
                    {formatDateTime(row.better.starts_at)} al{' '}
                    {formatDateTime(row.better.ends_at)}
                </Badge>
            )}
            {row.below_cost && (
                <Badge variant="outline" className={note}>
                    Sotto il costo medio
                </Badge>
            )}
        </span>
    );
}

const note =
    'max-w-full border-transparent bg-warning text-left whitespace-normal text-warning-foreground';

const count = (n: number) => (n === 1 ? '1 articolo' : `${n} articoli`);

/** Cosa cambierebbe salvando la promozione. */
export function PromotionPreview({ preview }: { preview: Preview }) {
    const [shown, setShown] = useState(STEP);
    const warnings = [
        preview.better > 0 &&
            `Per ${count(preview.better)} un’altra promozione è più conveniente: finché vale, si applica quella.`,
        (preview.below_cost ?? 0) > 0 &&
            `Per ${count(preview.below_cost ?? 0)} il prezzo scontato, senza IVA, va sotto il costo medio.`,
        preview.unchanged > 0 &&
            `Per ${count(preview.unchanged)} non cambia niente: il prezzo pieno è già uguale o più basso.`,
    ].filter((text): text is string => text !== false);

    return (
        <>
            <p className="text-sm">
                {preview.products === 0
                    ? 'Adesso nessun prodotto attivo è compreso. Varrà per quelli che aggiungerai alle categorie scelte.'
                    : `${preview.products === 1 ? '1 prodotto' : `${preview.products} prodotti`}. Le varianti con un prezzo proprio hanno una riga a parte.`}
            </p>
            {preview.starts_now && (
                <p className="rounded-lg bg-warning px-4 py-3 text-sm text-warning-foreground">
                    L’ora di inizio è già passata: salvando comincia subito.
                </p>
            )}
            {warnings.length > 0 && (
                <ul className="grid gap-1 rounded-lg bg-warning px-4 py-3 text-sm text-warning-foreground">
                    {warnings.map((text) => (
                        <li key={text}>{text}</li>
                    ))}
                </ul>
            )}
            {preview.rows.length > 0 && (
                <DataTable
                    columns={columns}
                    rows={preview.rows.slice(0, shown)}
                    rowKey={(row) => row.key}
                    caption="Anteprima dei prezzi"
                />
            )}
            {preview.rows.length > shown ? (
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 self-start"
                    onClick={() => setShown(shown + STEP)}
                >
                    Mostra altri
                </Button>
            ) : (
                preview.total > preview.rows.length && (
                    <p className="text-sm text-muted-foreground">
                        Sono mostrati i primi {preview.rows.length} prezzi su{' '}
                        {preview.total}, prima quelli con un avviso.
                    </p>
                )
            )}
        </>
    );
}
