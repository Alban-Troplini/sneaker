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
};

/** Tabella da 768 px in su, elenco di schede su telefono. */
export function DataTable<Row>({ columns, rows, rowKey, caption }: Props<Row>) {
    const [first, ...others] = columns;

    return (
        <>
            <ul className="space-y-3 md:hidden" aria-label={caption}>
                {rows.map((row) => (
                    <li
                        key={rowKey(row)}
                        className="rounded-xl border bg-card p-4"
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

            <div className="hidden overflow-x-auto rounded-xl border md:block">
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
                </table>
            </div>
        </>
    );
}
