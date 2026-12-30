import { t, tn } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ChartNoAxesColumn } from 'lucide-react';
import { BarList } from '@/components/bar-list';
import { ClosingCheck } from '@/components/closing-check';
import { EmptyState } from '@/components/empty-state';
import { FigureTiles, ReturnReasons } from '@/components/report-figures';
import { ReportPage, ReportSection } from '@/components/report-page';
import { StatTile } from '@/components/stat-tile';
import { formatCents } from '@/lib/format';
import { periodQuery } from '@/lib/reports';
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
    ora: t('Ora per ora'),
    giorno: t('Giorno per giorno'),
    mese: t('Mese per mese'),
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
            title={all ? t('Report vendite') : t('Le tue vendite in numeri')}
            description={
                all
                    ? t(
                          'Incasso netto = vendite meno resi. Un reso conta nel giorno in cui si fa.',
                      )
                    : t(
                          'Solo le tue vendite, meno i resi dei pezzi che hai venduto tu.',
                      )
            }
            period={period}
            all={all}
        >
            {locked && (
                <p className="text-sm">
                    {t('Sei entrato con il PIN: vedi solo i tuoi numeri.')}{' '}
                    <Link
                        href={unlock({ query: periodQuery(period) })}
                        className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
                    >
                        {t('Conferma la password per vedere quelli di tutti')}
                    </Link>
                </p>
            )}

            <div className="flex flex-col gap-3">
                <FigureTiles figures={figures} previous={previous} />
                {previous && (
                    <p className="text-sm text-muted-foreground">
                        {period.running
                            ? t(
                                  '“Prima” è :period, cioè allo stesso punto di adesso.',
                                  { period: period.previous_label ?? '' },
                              )
                            : t('“Prima” è :period.', {
                                  period: period.previous_label ?? '',
                              })}
                    </p>
                )}
            </div>

            {empty ? (
                <EmptyState
                    icon={ChartNoAxesColumn}
                    title={t('Nessuna vendita e nessun reso')}
                    description={t('Prova con un altro periodo.')}
                />
            ) : (
                <>
                    {money && <MoneyTiles money={money} />}
                    <ReportSection
                        id="andamento"
                        title={units[timeline.unit]}
                        description={t('Incasso netto, IVA inclusa.')}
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
                                        tn(
                                            ':count vendita|:count vendite',
                                            row.sales,
                                        ),
                                        ...(row.returns > 0
                                            ? [
                                                  tn(
                                                      ':count reso|:count resi',
                                                      row.returns,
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
                            title={t('Perché sono tornati')}
                            description={t(
                                'I pezzi venduti da te e resi nel periodo, chiunque abbia registrato il reso.',
                            )}
                        >
                            <ReturnReasons reasons={reasons} />
                        </ReportSection>
                    )}
                </>
            )}

            {check && (
                <ReportSection
                    id="casse"
                    title={t('Controllo con le chiusure')}
                    description={t(
                        'Il report conta il giorno, la chiusura tutto ciò che è passato dalla cassa: se una cassa resta aperta oltre la mezzanotte, la parte degli altri giorni è a parte.',
                    )}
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
            title={t('Denaro')}
            description={t(
                'Incassato meno rimborsato dà lo stesso incasso netto.',
            )}
        >
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    label={t('Incassato')}
                    value={formatCents(money.taken_cents)}
                >
                    {money.exchanged_cents > 0 && (
                        <span>
                            {t(
                                'Più :amount di cambi pagati con pezzi resi: non è denaro',
                                { amount: formatCents(money.exchanged_cents) },
                            )}
                        </span>
                    )}
                </StatTile>
                <StatTile
                    label={t('Rimborsato')}
                    value={formatCents(money.refunded_cents)}
                />
                <StatTile
                    label={t('Contanti')}
                    value={formatCents(money.cash_cents)}
                >
                    {t('Già tolti i rimborsi')}
                </StatTile>
                <StatTile
                    label={t('Carta')}
                    value={formatCents(money.card_cents)}
                >
                    {t('Già tolti i rimborsi')}
                </StatTile>
            </div>
        </ReportSection>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [{ title: t('Report'), href: index() }],
};
