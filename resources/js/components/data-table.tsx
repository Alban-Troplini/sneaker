import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Column<Row> = {
    key: string;
    header: string;
    cell: (row: Row) => ReactNode;
    /** Numeri e importi: allineati a destra nella tabella. */
    numeric?: boolean;
};

type Props<Row> = {
    /** La prima colonna fa da titolo della scheda su telefono. */
    columns: Column<Row>[];
    rows: Row[];
    rowKey: (row: Row) => string | number;
    caption: string;
    /** La somma delle righe, in fondo alla tabella e in cima alle schede. */
    total?: Row;
    /** Molte colonne di importi: resta in schede finché lo schermo non è da PC. */
    wide?: boolean;
};

/** Tabella da 768 px in su, elenco di schede su telefono. Con `wide` da 1280 px. */
export function DataTable<Row>({
    columns,
    rows,
    rowKey,
    caption,
    total,
    wide = false,
}: Props<Row>) {
    const [first, ...others] = columns;

    return (
        <>
            <ul
                className={cn(
                    'grid gap-3',
                    wide ? 'md:grid-cols-2 xl:hidden' : 'md:hidden',
                )}
                aria-label={caption}
            >
                {(total === undefined ? rows : [total, ...rows]).map((row) => (
                    <li
                        key={row === total ? 'total' : rowKey(row)}
                        className={cn(
                            'rounded-xl border bg-card p-4',
                            row === total && 'border-foreground/40 bg-muted/50',
                        )}
                    >
                        <div className="mb-3 font-medium">
                            {first?.cell(row)}
                        </div>
                        <dl className="space-y-2 text-sm">
                            {others.map((column) => (
                                <div
                                    key={column.key}
                                    className="flex items-center justify-between gap-4"
                                >
                                    <dt className="text-muted-foreground">
                                        {column.header}
                                    </dt>
                                    <dd className="text-right tabular-nums">
                                        {column.cell(row)}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </li>
                ))}
            </ul>

            <div
                className={cn(
                    'hidden overflow-x-auto rounded-xl border',
                    wide ? 'xl:block' : 'md:block',
                )}
            >
                <table className="w-full text-sm">
                    <caption className="sr-only">{caption}</caption>
                    <thead className="bg-muted/50 text-muted-foreground">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.key}
                                    scope="col"
                                    className={cn(
                                        'px-4 py-3 text-left font-medium',
                                        column.numeric && 'text-right',
                                    )}
                                >
                                    {column.header}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={rowKey(row)} className="border-t">
                                {columns.map((column) => (
                                    <td
                                        key={column.key}
                                        className={cn(
                                            'px-4 py-3',
                                            column.numeric &&
                                                'text-right tabular-nums',
                                        )}
                                    >
                                        {column.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                    {total !== undefined && (
                        <tfoot className="border-t-2 bg-muted/50 font-semibold">
                            <tr>
                                {columns.map((column) => (
                                    <td
                                        key={column.key}
                                        className={cn(
                                            'px-4 py-3',
                                            column.numeric &&
                                                'text-right tabular-nums',
                                        )}
                                    >
                                        {column.cell(total)}
                                    </td>
                                ))}
                            </tr>
                        </tfoot>
                    )}
                </table>
            </div>
        </>
    );
}
