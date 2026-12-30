import { CircleCheck } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { Badge } from '@/components/ui/badge';
import { Warning } from '@/components/warning';
import { formatCents, formatDateTime, formatSignedCents } from '@/lib/format';
import { count } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type {
    ClosingCheck as Check,
    ClosingCheckAmount,
    ClosingCheckRow,
} from '@/types';

/** I totali del periodo accanto a quelli delle casse, al centesimo. */
export function ClosingCheck({ check }: { check: Check }) {
    if (check.sessions === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Nel periodo nessuna cassa è stata aperta.
            </p>
        );
    }

    const elsewhere = check.amounts.some((row) => row.elsewhere_cents !== 0);

    return (
        <>
            {check.matches ? (
                <p className="flex items-start gap-2 rounded-xl border bg-success p-4 text-sm text-success-foreground">
                    <CircleCheck
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0"
                    />
                    <span>
                        <span className="font-semibold">
                            Coincide al centesimo
                        </span>{' '}
                        con {count(check.sessions, 'cassa', 'casse')}
                        {check.open > 0 &&
                            `, di cui ${count(check.open, 'ancora aperta', 'ancora aperte')}`}
                        .
                    </span>
                </p>
            ) : (
                <Warning title="I totali non coincidono con le chiusure">
                    <p>
                        Le casse da controllare sono qui sotto, con gli importi
                        che non tornano.
                    </p>
                </Warning>
            )}
            <DataTable
                columns={amountColumns.filter(
                    ({ key }) => key !== 'elsewhere' || elsewhere,
                )}
                rows={check.amounts}
                rowKey={({ label }) => label}
                caption="Totali del report e delle chiusure"
            />
            {check.rows.length > 0 && (
                <DataTable
                    columns={rowColumns}
                    rows={check.rows}
                    rowKey={({ id }) => id}
                    caption="Casse aperte, a cavallo di più giorni o da controllare"
                />
            )}
        </>
    );
}

const amountColumns: Column<ClosingCheckAmount>[] = [
    { key: 'label', header: 'Importo', cell: ({ label }) => label },
    {
        key: 'report',
        header: 'Nel report',
        numeric: true,
        cell: (row) => formatCents(row.report_cents),
    },
    {
        key: 'elsewhere',
        header: 'Fuori dal periodo',
        numeric: true,
        cell: (row) => formatCents(row.elsewhere_cents),
    },
    {
        key: 'closings',
        header: 'Nelle casse',
        numeric: true,
        cell: (row) => formatCents(row.closings_cents),
    },
    {
        key: 'difference',
        header: 'Differenza',
        numeric: true,
        cell: (row) => (
            <span
                className={cn(
                    'font-semibold',
                    row.difference_cents !== 0 && 'text-destructive-foreground',
                )}
            >
                {formatSignedCents(row.difference_cents)}
            </span>
        ),
    },
];

const rowColumns: Column<ClosingCheckRow>[] = [
    {
        key: 'register',
        header: 'Cassa',
        cell: (row) => (
            <>
                <span className="block font-medium wrap-anywhere">
                    {row.register}
                </span>
                <span className="block text-xs font-normal text-muted-foreground">
                    Aperta {formatDateTime(row.opened_at)}
                    {row.closed_at &&
                        `, chiusa ${formatDateTime(row.closed_at)}`}
                </span>
            </>
        ),
    },
    {
        key: 'state',
        header: 'Stato',
        cell: (row) => (
            <span className="flex flex-wrap justify-end gap-1 md:justify-start">
                {row.closed_at === null && (
                    <Badge variant="outline">Ancora aperta</Badge>
                )}
                {row.across && <Badge variant="outline">In più periodi</Badge>}
                {row.problems.map((problem) => (
                    <span
                        key={problem}
                        className="w-full text-sm wrap-anywhere text-destructive-foreground"
                    >
                        {problem}
                    </span>
                ))}
            </span>
        ),
    },
    {
        key: 'here',
        header: 'Incasso nel periodo',
        numeric: true,
        cell: (row) => formatCents(row.here_cents),
    },
    {
        key: 'elsewhere',
        header: 'Fuori dal periodo',
        numeric: true,
        cell: (row) => formatCents(row.elsewhere_cents),
    },
];
