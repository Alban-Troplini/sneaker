import type { PrinterType } from '@/types';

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
