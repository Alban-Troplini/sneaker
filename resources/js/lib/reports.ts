import { t } from '@/lib/i18n';
import { formatPercent } from '@/lib/format';
import type { ReportPeriod, ReportPeriodKind } from '@/types';

export const periodNames: Record<ReportPeriodKind, string> = {
    oggi: t('Oggi'),
    ieri: t('Ieri'),
    settimana: t('Settimana'),
    mese: t('Mese'),
    anno: t('Anno'),
    date: t('Date'),
};

/** I parametri per riaprire lo stesso periodo in un'altra pagina. */
export function periodQuery({
    kind,
    from,
    to,
}: Pick<ReportPeriod, 'kind' | 'from' | 'to'>): Record<string, string> {
    return kind === 'date'
        ? { periodo: kind, dal: from, al: to }
        : { periodo: kind };
}

/**
 * "+12,3%". Senza un valore di prima sopra lo zero una percentuale non vuol dire
 * niente: allora si mostrano solo i due numeri.
 */
export function formatChange(now: number, before: number): string | null {
    if (before <= 0) {
        return null;
    }

    const tenths = Math.round(((now - before) * 1000) / before);

    return tenths > 0
        ? `+${formatPercent(tenths)}`
        : tenths < 0
          ? `−${formatPercent(-tenths)}`
          : t('uguale');
}

/** "1 vendita", "3 vendite". */
export function count(number: number, one: string, many: string): string {
    return `${number} ${number === 1 ? one : many}`;
}
