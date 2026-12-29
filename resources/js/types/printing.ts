/** Gli stessi valori di App\Enums\PrinterType. */
export type PrinterType = 'etichette' | 'ricevute' | 'fatture';

export type Printer = {
    /** Apre il nome dei file: il servizio di stampa la riconosce da qui. */
    id: number;
    name: string;
    type: PrinterType;
    paper_width_mm: number;
    /** Vuota per la carta a rotolo delle ricevute. */
    paper_height_mm: number | null;
    system_name: string | null;
    active: boolean;
};

export type PrinterTypeOption = {
    value: PrinterType;
    has_height: boolean;
};

export type LabelPrinter = {
    id: number;
    name: string;
    paper_width_mm: number;
    paper_height_mm: number;
};

/** Gli stessi valori di App\Enums\PrintStatus. */
export type PrintStatus = 'in_attesa' | 'stampata' | 'errore';

export type PrintJob = {
    id: number;
    /** Gli stessi valori di App\Enums\PrintedDocument. */
    document: 'etichette' | 'ricevuta';
    /** Il carico da cui nascono le etichette, se c'è, oppure la vendita. */
    document_id: number | null;
    /** Il codice della vendita, solo per le ricevute. */
    sale_code: string | null;
    pages: number;
    printer: string;
    user: string;
    file_name: string;
    sent_at: string;
    status: PrintStatus;
    /** In attesa da più di 2 minuti. */
    late: boolean;
    /** Perché il file non è arrivato nella cartella. */
    error: string | null;
};
