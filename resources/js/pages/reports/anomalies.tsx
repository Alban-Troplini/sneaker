import { Link } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Pagination } from '@/components/pagination';
import { ReportPage, ReportSection } from '@/components/report-page';
import { RowLink } from '@/components/row-link';
import { StatTile } from '@/components/stat-tile';
import { Badge } from '@/components/ui/badge';
import {
    formatCents,
    formatDateTime,
    formatPieces,
    formatSignedCents,
} from '@/lib/format';
import { count } from '@/lib/reports';
import { show as showArticle } from '@/routes/articles';
import { index as closingsIndex } from '@/routes/closings';
import { anomalies, index } from '@/routes/reports';
import { show } from '@/routes/sales';
import type {
    AnomalyLine,
    ClosingDifference,
    PaginationData,
    ReportPeriod,
} from '@/types';

type Props = {
    period: ReportPeriod;
    counts: { stock: number; inactive: number };
    cash: { closings: number; missing_cents: number; extra_cents: number };
    lines: AnomalyLine[];
    pagination: PaginationData;
    closings: ClosingDifference[];
    closings_pagination: PaginationData;
};

const lineColumns: Column<AnomalyLine>[] = [
    {
        key: 'sale',
        header: 'Vendita',
        cell: (line) => (
            <RowLink
                href={show(line.sale_id)}
                label={line.sale_code}
                detail={formatDateTime(line.sold_at)}
                action="Apri la vendita"
            />
        ),
    },
    {
        key: 'article',
        header: 'Articolo',
        cell: (line) => (
            <Link
                href={showArticle(line.variant_code)}
                className="inline-flex min-h-11 flex-col justify-center wrap-anywhere"
                aria-label={`Giacenza di ${line.name}, ${line.color}, taglia ${line.size}`}
            >
                <span className="text-primary underline underline-offset-4">
                    {line.brand} {line.name}
                </span>
                <span className="text-xs text-muted-foreground">
                    {line.color}, {line.size} · {formatPieces(line.qty)}
                </span>
            </Link>
        ),
    },
    {
        key: 'who',
        header: 'Cassa e venditore',
        cell: (line) => (
            <>
                <span className="block wrap-anywhere">{line.register}</span>
                <span className="block text-xs wrap-anywhere text-muted-foreground">
                    {line.seller}
                </span>
            </>
        ),
    },
    {
        key: 'kind',
        header: 'Anomalia',
        cell: (line) => (
            <span className="flex flex-wrap justify-end gap-1 md:justify-start">
                {line.stock_anomaly && (
                    <Badge
                        variant="outline"
                        className="border-transparent bg-warning text-warning-foreground"
                    >
                        Senza giacenza
                    </Badge>
                )}
                {line.inactive && <Badge variant="outline">Disattivato</Badge>}
            </span>
        ),
    },
];

const closingColumns: Column<ClosingDifference>[] = [
    {
        key: 'register',
        header: 'Cassa',
        cell: (closing) => (
            <>
                <span className="block font-medium wrap-anywhere">
                    {closing.register}
                </span>
                <span className="block text-xs font-normal wrap-anywhere text-muted-foreground">
                    Chiusa {formatDateTime(closing.closed_at)},{' '}
                    {closing.closed_by}
                </span>
            </>
        ),
    },
    {
        key: 'expected',
        header: 'Attesi',
        numeric: true,
        cell: (closing) => formatCents(closing.expected_cents),
    },
    {
        key: 'counted',
        header: 'Contati',
        numeric: true,
        cell: (closing) => formatCents(closing.counted_cents),
    },
    {
        key: 'difference',
        header: 'Differenza',
        numeric: true,
        cell: (closing) => (
            <span className="font-semibold whitespace-nowrap">
                {formatSignedCents(
                    closing.counted_cents - closing.expected_cents,
                )}
            </span>
        ),
    },
];

export default function ReportAnomalies({
    period,
    counts,
    cash,
    lines,
    pagination,
    closings,
    closings_pagination: closingsPagination,
}: Props) {
    return (
        <ReportPage
            section="anomalie"
            title="Anomalie"
            description="Solo da consultare. Una giacenza sbagliata si corregge con una rettifica."
            period={period}
        >
            <div className="grid gap-3 lg:grid-cols-3">
                <StatTile label="Vendite senza giacenza" value={counts.stock}>
                    In negozio ne risultavano meno di quelli venduti
                </StatTile>
                <StatTile
                    label="Articoli disattivati venduti"
                    value={counts.inactive}
                >
                    Erano già nel carrello
                </StatTile>
                <StatTile label="Chiusure con differenza" value={cash.closings}>
                    {cash.closings > 0 && (
                        <span>
                            Mancano {formatCents(cash.missing_cents)}, avanzano{' '}
                            {formatCents(cash.extra_cents)}
                        </span>
                    )}
                    <span>Non cambia l’incasso</span>
                </StatTile>
            </div>
            <ReportSection
                id="vendite"
                title="Vendite da controllare"
                description={
                    pagination.total > 0
                        ? count(
                              pagination.total,
                              'riga di vendita',
                              'righe di vendita',
                          )
                        : undefined
                }
            >
                {lines.length > 0 ? (
                    <>
                        <DataTable
                            columns={lineColumns}
                            rows={lines}
                            rowKey={({ id }) => id}
                            caption="Vendite da controllare"
                        />
                        <Pagination pagination={pagination} keepState />
                    </>
                ) : (
                    <EmptyState
                        icon={CircleCheck}
                        title="Nessuna vendita da controllare"
                    />
                )}
            </ReportSection>
            <ReportSection id="chiusure" title="Differenze di cassa">
                {closings.length > 0 ? (
                    <>
                        <DataTable
                            columns={closingColumns}
                            rows={closings}
                            rowKey={({ id }) => id}
                            caption="Chiusure con una differenza"
                        />
                        <Pagination pagination={closingsPagination} keepState />
                        <Link
                            href={closingsIndex()}
                            className="inline-flex min-h-11 items-center self-start text-sm text-primary underline underline-offset-4"
                        >
                            Tutte le chiusure
                        </Link>
                    </>
                ) : (
                    <EmptyState
                        icon={CircleCheck}
                        title="Nessuna differenza di cassa"
                    />
                )}
            </ReportSection>
        </ReportPage>
    );
}

ReportAnomalies.layout = {
    breadcrumbs: [
        { title: 'Report', href: index() },
        { title: 'Anomalie', href: anomalies() },
    ],
};
