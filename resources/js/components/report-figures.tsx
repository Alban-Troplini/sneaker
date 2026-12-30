import { t, tn } from '@/lib/i18n';
import { StatTile } from '@/components/stat-tile';
import { formatCents, formatPieces, formatTenths } from '@/lib/format';
import { formatChange } from '@/lib/reports';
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
            {change
                ? t('Prima: :value (:change)', {
                      value: format(before),
                      change,
                  })
                : t('Prima: :value', { value: format(before) })}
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
                label={t('Incasso netto')}
                value={formatCents(figures.net_cents)}
            >
                <span>
                    {t('Venduto :sold, reso :returned', {
                        sold: formatCents(figures.sold_cents),
                        returned: formatCents(figures.returned_cents),
                    })}
                </span>
                <Before
                    now={figures.net_cents}
                    before={previous?.net_cents}
                    format={formatCents}
                />
            </StatTile>
            <StatTile label={t('Vendite')} value={figures.sales}>
                <span>
                    {tn(':count scontrino|:count scontrini', figures.receipts)},{' '}
                    {tn(':count cambio|:count cambi', figures.exchanges)}
                </span>
                <Before now={figures.sales} before={previous?.sales} />
            </StatTile>
            <StatTile
                label={t('Scontrino medio')}
                value={
                    figures.average_receipt_cents === null
                        ? '–'
                        : formatCents(figures.average_receipt_cents)
                }
            >
                <span>
                    {figures.pieces_per_receipt_tenths === null
                        ? t('Nessuno scontrino nel periodo')
                        : t(':number pezzi per scontrino', {
                              number: formatTenths(
                                  figures.pieces_per_receipt_tenths,
                              ),
                          })}
                </span>
                <Before
                    now={figures.average_receipt_cents}
                    before={previous?.average_receipt_cents}
                    format={formatCents}
                />
            </StatTile>
            <StatTile label={t('Resi')} value={figures.returns}>
                <span>
                    {t('Valore :amount', {
                        amount: formatCents(figures.returned_cents),
                    })}
                </span>
                <Before now={figures.returns} before={previous?.returns} />
            </StatTile>
        </div>
    );
}

export function ReturnReasons({ reasons }: { reasons: ReturnReasonRow[] }) {
    return (
        <BarList
            label={t('Motivi dei resi')}
            bars={reasons.map(({ reason, pieces, value_cents: value }) => ({
                key: reason,
                label: returnReasons[reason],
                value: pieces,
                text: formatPieces(pieces),
                detail: formatCents(value),
            }))}
        />
    );
}
