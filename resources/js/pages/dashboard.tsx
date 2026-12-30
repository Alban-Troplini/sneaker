import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { Before } from '@/components/report-figures';
import { StatTile } from '@/components/stat-tile';
import { Warning } from '@/components/warning';
import { formatCents, formatDateTime, formatDayAndTime } from '@/lib/format';
import { dashboard } from '@/routes';
import { index as lowStockIndex } from '@/routes/low-stock';
import { index as printsIndex } from '@/routes/prints';
import {
    anomalies as reportAnomalies,
    index as report,
    returns as reportReturns,
} from '@/routes/reports';
import type { ReportFigures } from '@/types';

type Props = {
    /** Cosa non va nei backup, in parole semplici; di solito vuoto. */
    backup_problems: string[];
    today: ReportFigures;
    previous: ReportFigures | null;
    previous_label: string | null;
    open_registers: {
        id: number;
        name: string;
        opened_at: string;
        /** Aperta da un giorno prima. */
        old: boolean;
    }[];
    /** Vuoto se nessun articolo ha una soglia. */
    low_stock: { low: number; out: number } | null;
    anomalies: {
        stock: number;
        inactive: number;
        closings: number;
        days: number;
        query: Record<string, string>;
    };
    /** Arriva dopo la pagina; vuoto per chi non vede le stampe. */
    prints?: { failed: number; late: number; pending: number } | null;
};

const TODAY = { periodo: 'oggi' };

export default function Dashboard({
    backup_problems: backupProblems,
    today,
    previous,
    previous_label: previousLabel,
    open_registers: registers,
    low_stock: lowStock,
    anomalies,
    prints,
}: Props) {
    const old = registers.some((register) => register.old);
    const strange = anomalies.stock + anomalies.inactive + anomalies.closings;

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Dashboard"
                    description="La situazione del negozio in un colpo d'occhio"
                />
                {backupProblems.length > 0 && (
                    <Warning title="I backup hanno bisogno di te">
                        {backupProblems.map((problem) => (
                            <p key={problem}>{problem}</p>
                        ))}
                        <p>
                            Cosa fare è scritto nelle istruzioni del server,
                            alla voce Backup.
                        </p>
                    </Warning>
                )}
                <section aria-label="Oggi" className="flex flex-col gap-3">
                    <h2 className="text-lg font-semibold">Oggi</h2>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <StatTile
                            label="Incasso netto"
                            value={formatCents(today.net_cents)}
                            href={report({ query: TODAY })}
                        >
                            <Before
                                now={today.net_cents}
                                before={previous?.net_cents}
                                format={formatCents}
                            />
                        </StatTile>
                        <StatTile
                            label="Vendite"
                            value={today.sales}
                            href={report({ query: TODAY })}
                        >
                            <Before
                                now={today.sales}
                                before={previous?.sales}
                            />
                        </StatTile>
                        <StatTile
                            label="Resi"
                            value={today.returns}
                            href={reportReturns({ query: TODAY })}
                        >
                            <span>
                                Valore {formatCents(today.returned_cents)}
                            </span>
                        </StatTile>
                        <StatTile
                            label="Casse aperte"
                            value={registers.length}
                            alert={old}
                            href={`${report.url({ query: TODAY })}#casse`}
                        >
                            {registers.map((register) => (
                                <span key={register.id}>
                                    {register.name},{' '}
                                    {register.old
                                        ? `aperta dal ${formatDateTime(register.opened_at)}: da chiudere`
                                        : formatDayAndTime(register.opened_at)}
                                </span>
                            ))}
                        </StatTile>
                    </div>
                    {previousLabel && (
                        <p className="text-sm text-muted-foreground">
                            “Prima” è {previousLabel}.
                        </p>
                    )}
                </section>
                <section
                    aria-label="Da controllare"
                    className="flex flex-col gap-3"
                >
                    <h2 className="text-lg font-semibold">Da controllare</h2>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <StatTile
                            label="Sotto scorta"
                            value={lowStock?.low ?? '–'}
                            alert={(lowStock?.low ?? 0) > 0}
                            href={lowStockIndex()}
                        >
                            {lowStock === null
                                ? 'Nessuna soglia impostata'
                                : `Taglie sotto la soglia, ${lowStock.out} senza pezzi in negozio`}
                        </StatTile>
                        <StatTile
                            label={`Anomalie, ultimi ${anomalies.days} giorni`}
                            value={strange}
                            alert={strange > 0}
                            href={reportAnomalies({ query: anomalies.query })}
                        >
                            {strange > 0 && (
                                <>
                                    <span>
                                        Senza giacenza: {anomalies.stock}
                                    </span>
                                    <span>
                                        Disattivati venduti:{' '}
                                        {anomalies.inactive}
                                    </span>
                                    <span>
                                        Differenze di cassa:{' '}
                                        {anomalies.closings}
                                    </span>
                                </>
                            )}
                        </StatTile>
                        {prints !== null && <PrintsTile prints={prints} />}
                    </div>
                </section>
            </div>
        </>
    );
}

function PrintsTile({ prints }: Pick<Props, 'prints'>) {
    return (
        <StatTile
            label="Stampe da controllare"
            value={prints ? prints.failed + prints.late : '…'}
            alert={prints ? prints.failed + prints.late > 0 : false}
            href={printsIndex()}
        >
            {prints ? (
                <>
                    <span>In errore: {prints.failed}</span>
                    <span>
                        In attesa: {prints.pending}
                        {prints.late > 0 &&
                            `, di cui ${prints.late} da più di 2 minuti`}
                    </span>
                </>
            ) : (
                'Controllo la cartella…'
            )}
        </StatTile>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
