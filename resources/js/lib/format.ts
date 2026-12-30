import { t, tn } from '@/lib/i18n';

/**
 * Importi, numeri, date e ore hanno lo stesso formato in tutte le lingue: 129,90 €,
 * 30/12/26, 13:38. Per questo qui resta sempre "it-IT".
 */
const euro = new Intl.NumberFormat('it-IT', {
    style: 'currency',
    currency: 'EUR',
});

const dateTime = new Intl.DateTimeFormat('it-IT', {
    dateStyle: 'short',
    timeStyle: 'short',
});

// I giorni senza ora valgono come mezzanotte UTC: così non cambiano mai.
const date = new Intl.DateTimeFormat('it-IT', {
    dateStyle: 'short',
    timeZone: 'UTC',
});

const averageCost = new Intl.NumberFormat('it-IT', {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: 2,
    maximumFractionDigits: 4,
});

/** Gli importi arrivano dal server in centesimi interi: 12990 → 129,90 €. */
export function formatCents(cents: number): string {
    return euro.format(cents / 100);
}

export function formatDateTime(value: string | Date): string {
    return dateTime.format(new Date(value));
}

const time = new Intl.DateTimeFormat('it-IT', { timeStyle: 'short' });

/** "Oggi, 10:42", "Ieri, 18:55", oppure la data per i giorni prima. */
export function formatDayAndTime(value: string): string {
    const moment = new Date(value);
    const day = new Date();

    if (moment.toDateString() === day.toDateString()) {
        return t('Oggi, :time', { time: time.format(moment) });
    }

    day.setDate(day.getDate() - 1);

    return moment.toDateString() === day.toDateString()
        ? t('Ieri, :time', { time: time.format(moment) })
        : formatDateTime(moment);
}

/** Un giorno senza ora: "2026-12-30" → 30/12/26. */
export function formatDate(day: string): string {
    return date.format(new Date(day));
}

/** Il costo medio arriva in euro con quattro decimali: "10.6667" → 10,6667 €. */
export function formatAverageCost(euros: string): string {
    return averageCost.format(Number(euros));
}

export function formatPieces(pieces: number): string {
    return tn(':count pezzo|:count pezzi', pieces);
}

/** Per i campi in cui si scrive un prezzo: 12990 → "129,90". */
export function centsToInput(cents: number): string {
    return (cents / 100).toFixed(2).replace('.', ',');
}

/** Legge un importo scritto a mano, con le stesse regole di App\Support\Money. */
export function inputToCents(value: string): number | null {
    let text = value.trim();

    if (/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(text)) {
        text = text.replaceAll('.', '');
    }

    const parts = /^(\d{1,7})(?:[.,](\d{1,2}))?$/.exec(text);

    return parts
        ? Number(parts[1]) * 100 + Number((parts[2] ?? '').padEnd(2, '0'))
        : null;
}

export function formatLabels(labels: number): string {
    return tn(':count etichetta|:count etichette', labels);
}

const decimal = new Intl.NumberFormat('it-IT', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});

/** Una media in decimi: 42 → "4,2". */
export function formatTenths(tenths: number): string {
    return decimal.format(tenths / 10);
}

/** Una percentuale in decimi, senza lo zero inutile: 40 → "4%", 33 → "3,3%". */
export function formatPercent(tenths: number): string {
    return `${tenths % 10 === 0 ? tenths / 10 : formatTenths(tenths)}%`;
}

/** Con il segno anche quando è positivo: "+12,00 €", "-3,50 €", "0,00 €". */
export function formatSignedCents(cents: number): string {
    return `${cents > 0 ? '+' : ''}${formatCents(cents)}`;
}
