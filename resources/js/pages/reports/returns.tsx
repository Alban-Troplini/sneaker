import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { DefectsNote, Defects } from '@/components/rating-figures';
import { Before, ReturnReasons } from '@/components/report-figures';
import { ReportPage, ReportSection } from '@/components/report-page';
import { RowLink } from '@/components/row-link';
import { StatTile } from '@/components/stat-tile';
import { formatCents } from '@/lib/format';
import { edit } from '@/routes/products/ratings';
import { index, returns as returnsRoute } from '@/routes/reports';
import type {
    ProductDefects,
    ReportFigures,
    ReportPeriod,
    ReturnOutcome,
    ReturnReasonRow,
} from '@/types';

type Props = {
    period: ReportPeriod;
    figures: ReportFigures;
    previous: ReportFigures | null;
    reasons: ReturnReasonRow[];
    outcomes: Record<ReturnOutcome, number>;
    /** Vuoto per chi non vede il rating. */
    defects: ProductDefects[] | null;
    reliable_from: number;
};

const columns: Column<ProductDefects>[] = [
    {
        key: 'name',
        header: 'Prodotto',
        cell: (product) => (
            <RowLink
                href={edit(product.id)}
                label={product.name}
                detail={product.brand}
                action="Voti di"
            />
        ),
    },
    {
        key: 'pieces',
        header: 'Resi per difetto nel periodo',
        numeric: true,
        cell: ({ pieces }) => pieces,
    },
    {
        key: 'defects',
        header: 'Da sempre',
        numeric: true,
        cell: ({ defects }) => <Defects defects={defects} />,
    },
];

export default function ReportReturns({
    period,
    figures,
    previous,
    reasons,
    outcomes,
    defects,
    reliable_from: reliableFrom,
}: Props) {
    return (
        <ReportPage
            section="resi"
            title="Resi"
            description="I resi registrati nel periodo, anche di vendite più vecchie."
            period={period}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <StatTile label="Resi" value={figures.returns}>
                    <span>
                        Rimborsi {outcomes.rimborso}, cambi {outcomes.cambio}
                    </span>
                    <Before now={figures.returns} before={previous?.returns} />
                </StatTile>
                <StatTile
                    label="Valore"
                    value={formatCents(figures.returned_cents)}
                >
                    <span>Al prezzo pagato, IVA inclusa</span>
                    <Before
                        now={figures.returned_cents}
                        before={previous?.returned_cents}
                        format={formatCents}
                    />
                </StatTile>
            </div>
            {previous && (
                <p className="-mt-3 text-sm text-muted-foreground">
                    “Prima” è {period.previous_label}.
                </p>
            )}
            <ReportSection
                id="motivi"
                title="Motivi"
                description="Si contano i pezzi: un reso può avere più motivi."
            >
                <ReturnReasons reasons={reasons} />
            </ReportSection>
            {defects && defects.length > 0 && (
                <ReportSection
                    id="difetti"
                    title="Prodotti tornati per difetto"
                >
                    <DataTable
                        columns={columns}
                        rows={defects}
                        rowKey={({ id }) => id}
                        caption="Prodotti tornati per difetto"
                    />
                    <DefectsNote reliableFrom={reliableFrom} />
                </ReportSection>
            )}
        </ReportPage>
    );
}

ReportReturns.layout = {
    breadcrumbs: [
        { title: 'Report', href: index() },
        { title: 'Resi', href: returnsRoute() },
    ],
};
