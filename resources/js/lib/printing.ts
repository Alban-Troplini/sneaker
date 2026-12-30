import { t } from '@/lib/i18n';
import { formatDateTime } from '@/lib/format';
import type { PrinterType, PrintOutcome } from '@/types';

export const printerTypes: Record<PrinterType, string> = {
    etichette: t('Etichette'),
    ricevute: t('Ricevute'),
    fatture: t('Fatture'),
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
        return t('Non è mai stata mandata in stampa.');
    }

    const when = formatDateTime(print.sent_at);

    if (print.status === 'stampata') {
        return t('Stampata su :printer, :when.', {
            printer: print.printer,
            when,
        });
    }

    if (print.status === 'errore') {
        return t('Non stampata. :error', {
            error:
                print.error ??
                t('Il servizio di stampa non è riuscito a stamparla.'),
        });
    }

    if (print.status === 'annullata') {
        return t('Stampa annullata, :when.', { when });
    }

    return print.late
        ? t('In attesa dalle :when su :printer: controlla la stampante.', {
              when,
              printer: print.printer,
          })
        : t('In attesa su :printer.', { printer: print.printer });
}
