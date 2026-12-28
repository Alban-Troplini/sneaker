const euro = new Intl.NumberFormat('it-IT', {
    style: 'currency',
    currency: 'EUR',
});

const dateTime = new Intl.DateTimeFormat('it-IT', {
    dateStyle: 'short',
    timeStyle: 'short',
});

/** Gli importi arrivano dal server in centesimi interi: 12990 → 129,90 €. */
export function formatCents(cents: number): string {
    return euro.format(cents / 100);
}

export function formatDateTime(value: string | Date): string {
    return dateTime.format(new Date(value));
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
