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
