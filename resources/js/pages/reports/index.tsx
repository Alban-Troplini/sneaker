import { Link } from '@inertiajs/react';
import { ChartNoAxesColumn } from 'lucide-react';
import { BarList } from '@/components/bar-list';
import { ClosingCheck } from '@/components/closing-check';
import { EmptyState } from '@/components/empty-state';
import { FigureTiles, ReturnReasons } from '@/components/report-figures';
import { ReportPage, ReportSection } from '@/components/report-page';
import { StatTile } from '@/components/stat-tile';
import { formatCents } from '@/lib/format';
import { count, periodQuery } from '@/lib/reports';
import { index, unlock } from '@/routes/reports';
import type {
    ClosingCheck as Check,
    ReportFigures,
    ReportMoney,
    ReportPeriod,
    ReportTimeline,
    ReturnReasonRow,
} from '@/types';

type Props = {
    period: ReportPeriod;
    figures: ReportFigures;
    previous: ReportFigures | null;
    timeline: ReportTimeline;
    reasons: ReturnReasonRow[];
    /** Vuoti per chi vede solo le proprie vendite. */
    money: ReportMoney | null;
    check: Check | null;
    all: boolean;
    /** Vero se i numeri di tutti si vedono dopo aver confermato la password. */
    locked: boolean;
};

const units: Record<ReportTimeline['unit'], string> = {
    ora: 'Ora per ora',
    giorno: 'Giorno per giorno',
    mese: 'Mese per mese',
};

export default function ReportsIndex({
    period,
    figures,
    previous,
    timeline,
    reasons,
    money,
    check,
    all,
    locked,
}: Props) {
    const empty = figures.sales + figures.returns === 0;

    return (
        <ReportPage
            section="vendite"
            title={all ? 'Report vendite' : 'Le tue vendite in numeri'}
            description={
                all
                    ? 'Incasso netto = vendite meno resi. Un reso conta nel giorno in cui si fa.'
                    : 'Solo le tue vendite, meno i resi dei pezzi che hai venduto tu.'
            }
            period={period}
            all={all}
        >
            {locked && (
                <p className="text-sm">
                    Sei entrato con il PIN: vedi solo i tuoi numeri.{' '}
                    <Link
                        href={unlock({ query: periodQuery(period) })}
                        className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
                    >
                        Conferma la password per vedere quelli di tutti
                    </Link>
                </p>
            )}

            <div className="flex flex-col gap-3">
                <FigureTiles figures={figures} previous={previous} />
                {previous && (
                    <p className="text-sm text-muted-foreground">
                        “Prima” è {period.previous_label}
                        {period.running && ', cioè allo stesso punto di adesso'}
                        .
                    </p>
                )}
            </div>

            {empty ? (
                <EmptyState
                    icon={ChartNoAxesColumn}
                    title="Nessuna vendita e nessun reso"
                    description="Prova con un altro periodo."
                />
            ) : (
                <>
                    {money && <MoneyTiles money={money} />}
                    <ReportSection
                        id="andamento"
                        title={units[timeline.unit]}
                        description="Incasso netto, IVA inclusa."
                    >
                        <BarList
                            label={units[timeline.unit]}
                            bars={timeline.rows.map((row) => ({
                                key: row.key,
                                label: row.label,
                                value: row.net_cents,
                                text: formatCents(row.net_cents),
                                detail:
                                    row.sales + row.returns > 0 &&
                                    [
                                        count(row.sales, 'vendita', 'vendite'),
                                        ...(row.returns > 0
                                            ? [
                                                  count(
                                                      row.returns,
                                                      'reso',
                                                      'resi',
                                                  ),
                                              ]
                                            : []),
                                    ].join(', '),
                            }))}
                        />
                    </ReportSection>
                    {!all && figures.returns > 0 && (
                        <ReportSection
                            id="resi"
                            title="Perché sono tornati"
                            description="I pezzi venduti da te e resi nel periodo, chiunque abbia registrato il reso."
                        >
                            <ReturnReasons reasons={reasons} />
                        </ReportSection>
                    )}
                </>
            )}

            {check && (
                <ReportSection
                    id="casse"
                    title="Controllo con le chiusure"
                    description="Il report conta il giorno, la chiusura tutto ciò che è passato dalla cassa: se una cassa resta aperta oltre la mezzanotte, la parte degli altri giorni è a parte."
                >
                    <ClosingCheck check={check} />
                </ReportSection>
            )}
        </ReportPage>
    );
}

/** Il denaro vero, quello che si confronta con le chiusure. */
function MoneyTiles({ money }: { money: ReportMoney }) {
    return (
        <ReportSection
            id="denaro"
            title="Denaro"
            description="Incassato meno rimborsato dà lo stesso incasso netto."
        >
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    label="Incassato"
                    value={formatCents(money.taken_cents)}
                >
                    {money.exchanged_cents > 0 && (
                        <span>
                            Più {formatCents(money.exchanged_cents)} di cambi
                            pagati con pezzi resi: non è denaro
                        </span>
                    )}
                </StatTile>
                <StatTile
                    label="Rimborsato"
                    value={formatCents(money.refunded_cents)}
                />
                <StatTile
                    label="Contanti"
                    value={formatCents(money.cash_cents)}
                >
                    Già tolti i rimborsi
                </StatTile>
                <StatTile label="Carta" value={formatCents(money.card_cents)}>
                    Già tolti i rimborsi
                </StatTile>
            </div>
        </ReportSection>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [{ title: 'Report', href: index() }],
};
