import { StatTile } from '@/components/stat-tile';
import { formatCents, formatTenths } from '@/lib/format';
import { count, formatChange } from '@/lib/reports';
import { returnReasons } from '@/lib/returns';
import { BarList } from '@/components/bar-list';
import type { ReportFigures, ReturnReasonRow } from '@/types';

/** Il valore di prima, con la differenza in percentuale se vuol dire qualcosa. */
export function Before({
    now,
    before,
    format = String,
}: {
    now: number | null;
    before: number | null | undefined;
    format?: (value: number) => string;
}) {
    if (before === null || before === undefined) {
        return null;
    }

    const change = now === null ? null : formatChange(now, before);

    return (
        <span>
            Prima: {format(before)}
            {change && ` (${change})`}
        </span>
    );
}

/** I quattro numeri di ogni periodo: gli stessi per il negozio e per un venditore. */
export function FigureTiles({
    figures,
    previous,
}: {
    figures: ReportFigures;
    previous: ReportFigures | null;
}) {
    return (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <StatTile
                label="Incasso netto"
                value={formatCents(figures.net_cents)}
            >
                <span>
                    Venduto {formatCents(figures.sold_cents)}, reso{' '}
                    {formatCents(figures.returned_cents)}
                </span>
                <Before
                    now={figures.net_cents}
                    before={previous?.net_cents}
                    format={formatCents}
                />
            </StatTile>
            <StatTile label="Vendite" value={figures.sales}>
                <span>
                    {count(figures.receipts, 'scontrino', 'scontrini')},{' '}
                    {count(figures.exchanges, 'cambio', 'cambi')}
                </span>
                <Before now={figures.sales} before={previous?.sales} />
            </StatTile>
            <StatTile
                label="Scontrino medio"
                value={
                    figures.average_receipt_cents === null
                        ? '–'
                        : formatCents(figures.average_receipt_cents)
                }
            >
                <span>
                    {figures.pieces_per_receipt_tenths === null
                        ? 'Nessuno scontrino nel periodo'
                        : `${formatTenths(figures.pieces_per_receipt_tenths)} pezzi per scontrino`}
                </span>
                <Before
                    now={figures.average_receipt_cents}
                    before={previous?.average_receipt_cents}
                    format={formatCents}
                />
            </StatTile>
            <StatTile label="Resi" value={figures.returns}>
                <span>Valore {formatCents(figures.returned_cents)}</span>
                <Before now={figures.returns} before={previous?.returns} />
            </StatTile>
        </div>
    );
}

export function ReturnReasons({ reasons }: { reasons: ReturnReasonRow[] }) {
    return (
        <BarList
            label="Motivi dei resi"
            bars={reasons.map(({ reason, pieces, value_cents: value }) => ({
                key: reason,
                label: returnReasons[reason],
                value: pieces,
                text: count(pieces, 'pezzo', 'pezzi'),
                detail: formatCents(value),
            }))}
        />
    );
}
