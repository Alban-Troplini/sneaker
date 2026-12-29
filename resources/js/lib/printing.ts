import { formatDateTime } from '@/lib/format';
import type { PrinterType, PrintOutcome } from '@/types';

export const printerTypes: Record<PrinterType, string> = {
    etichette: 'Etichette',
    ricevute: 'Ricevute',
    fatture: 'Fatture',
};

/** "50 × 30 mm", oppure "80 mm" per la carta a rotolo. */
export function formatPaper(printer: {
    paper_width_mm: number;
    paper_height_mm: number | null;
}): string {
    return printer.paper_height_mm === null
        ? `${printer.paper_width_mm} mm`
        : `${printer.paper_width_mm} × ${printer.paper_height_mm} mm`;
}

/** Com'è andata l'ultima stampa di una ricevuta, in una frase. */
export function describePrint(print: PrintOutcome | null): string {
    if (print === null) {
        return 'Non è mai stata mandata in stampa.';
    }

    const when = formatDateTime(print.sent_at);

    if (print.status === 'stampata') {
        return `Stampata su ${print.printer}, ${when}.`;
    }

    if (print.status === 'errore') {
        return `Non stampata. ${print.error ?? 'Il servizio di stampa non è riuscito a stamparla.'}`;
    }

    if (print.status === 'annullata') {
        return `Stampa annullata, ${when}.`;
    }

    return print.late
        ? `In attesa dalle ${when} su ${print.printer}: controlla la stampante.`
        : `In attesa su ${print.printer}.`;
}
