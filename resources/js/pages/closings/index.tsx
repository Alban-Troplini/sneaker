import { Head } from '@inertiajs/react';
import { Wallet } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { formatCents, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/closings';
import type { Closing, PaginationData } from '@/types';

const columns: Column<Closing>[] = [
    {
        key: 'register',
        header: 'Cassa',
        cell: (closing) => (
            <>
                <span className="block font-medium wrap-anywhere">
                    {closing.register}
                </span>
                <span className="block text-sm font-normal wrap-anywhere">
                    Chiusa {formatDateTime(closing.closed_at)},{' '}
                    {closing.closed_by}
                </span>
                <span className="block text-xs font-normal wrap-anywhere text-muted-foreground">
                    Aperta {formatDateTime(closing.opened_at)},{' '}
                    {closing.opened_by}
                </span>
            </>
        ),
    },
    {
        key: 'sales',
        header: 'Vendite e rimborsi',
        numeric: true,
        cell: (closing) => (
            <Amounts
                rows={[
                    ['Vendite', total(closing.sales), true],
                    ['contanti', closing.sales.contanti],
                    ['carta', closing.sales.carta],
                    ['Rimborsi', -total(closing.refunds), true],
                    ['contanti', -closing.refunds.contanti],
                    ['carta', -closing.refunds.carta],
                    ...(closing.exchanged_cents > 0
                        ? [
                              [
                                  'coperti da cambi',
                                  closing.exchanged_cents,
                              ] satisfies AmountLine,
                          ]
                        : []),
                ]}
            />
        ),
    },
    {
        key: 'drawer',
        header: 'Contanti nel cassetto',
        numeric: true,
        cell: (closing) => (
            <>
                <Amounts
                    rows={[
                        ['fondo', closing.opening_cents],
                        ['Attesi', closing.expected_cents, true],
                        ['Contati', closing.counted_cents, true],
                    ]}
                />
                <Difference
                    cents={closing.counted_cents - closing.expected_cents}
                />
            </>
        ),
    },
];

type Props = {
    closings: Closing[];
    pagination: PaginationData;
};

export default function ClosingsIndex({ closings, pagination }: Props) {
    return (
        <>
            <Head title="Chiusure di cassa" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Chiusure di cassa"
                    description="Attesi = fondo iniziale più contanti incassati, meno quelli rimborsati. Una chiusura non si modifica."
                />
                {closings.length > 0 ? (
                    <DataTable
                        columns={columns}
                        rows={closings}
                        rowKey={(closing) => closing.id}
                        caption="Chiusure di cassa"
                    />
                ) : (
                    <EmptyState
                        icon={Wallet}
                        title="Nessuna chiusura"
                        description="Le casse si aprono e si chiudono dalla pagina Cassa."
                    />
                )}
                <Pagination pagination={pagination} />
            </div>
        </>
    );
}

/** Etichetta, importo e se è una riga principale. */
type AmountLine = [label: string, cents: number, strong?: boolean];

function total({ contanti, carta }: Closing['sales']): number {
    return contanti + carta;
}

/** Importi incolonnati, con quelli di dettaglio più piccoli. */
function Amounts({ rows }: { rows: AmountLine[] }) {
    return (
        <span className="ml-auto grid w-fit grid-cols-[auto_auto] items-baseline gap-x-3">
            {rows.map(([label, cents, strong], index) => (
                <span
                    key={index}
                    className={cn(
                        'col-span-2 grid grid-cols-subgrid items-baseline',
                        strong
                            ? 'font-medium not-first:mt-1'
                            : 'text-xs text-muted-foreground',
                    )}
                >
                    <span className="text-left">{label}</span>
                    <span className="whitespace-nowrap">
                        {/* Un rimborso di zero non ha il segno meno. */}
                        {formatCents(cents === 0 ? 0 : cents)}
                    </span>
                </span>
            ))}
        </span>
    );
}

function Difference({ cents }: { cents: number }) {
    return (
        <span
            className={cn(
                'mt-2 inline-block rounded-md px-2 py-1 font-semibold whitespace-nowrap',
                cents === 0
                    ? 'bg-success text-success-foreground'
                    : 'bg-warning text-warning-foreground',
            )}
        >
            Differenza {cents > 0 && '+'}
            {formatCents(cents)}
        </span>
    );
}

ClosingsIndex.layout = {
    breadcrumbs: [{ title: 'Chiusure di cassa', href: index() }],
};
