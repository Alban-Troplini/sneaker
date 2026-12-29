import { router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { EmailStatusBadge, PrintStatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import { print } from '@/routes/invoices';
import type { InvoiceDocument } from '@/types';

export function ReprintInvoiceButton({
    invoice,
}: {
    invoice: InvoiceDocument;
}) {
    const [printing, setPrinting] = useState(false);

    return (
        <Button
            size="lg"
            disabled={printing}
            onClick={() =>
                router.post(
                    print(invoice.id),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setPrinting(true),
                        onFinish: () => setPrinting(false),
                    },
                )
            }
        >
            {printing ? <Spinner /> : <Printer />}
            {invoice.print === null ? 'Stampa' : 'Ristampa'}{' '}
            {invoice.type === 'fattura' ? 'fattura' : 'nota'}
        </Button>
    );
}

/** Com'è andata l'ultima stampa della fattura. */
export function InvoicePrintPanel({
    print: job,
}: Pick<InvoiceDocument, 'print'>) {
    return (
        <section className="grid content-start gap-2 rounded-xl border bg-card p-4">
            <div className="flex items-center justify-between gap-3">
                <h2 className="font-semibold">Stampa</h2>
                <PrintStatusBadge status={job?.status ?? null} />
            </div>
            <p className="text-sm wrap-anywhere">
                {job === null
                    ? 'Non è mai stata mandata in stampa.'
                    : `${job.printer}, ${formatDateTime(job.sent_at)}.`}
            </p>
            {job?.status === 'errore' && (
                <p className="text-sm wrap-anywhere text-destructive">
                    {job.error ??
                        'Il servizio di stampa non è riuscito a stamparla.'}
                </p>
            )}
            {job?.late && (
                <p className="text-sm text-destructive">
                    In attesa da più di 2 minuti: controlla la stampante.
                </p>
            )}
        </section>
    );
}

/** Tutti gli invii della fattura, dal più recente. */
export function InvoiceEmailsPanel({
    emails,
    mailReady,
}: Pick<InvoiceDocument, 'emails'> & { mailReady: boolean }) {
    return (
        <section className="grid content-start gap-2 rounded-xl border bg-card p-4">
            <h2 className="font-semibold">Email</h2>
            {emails.length === 0 && (
                <p className="text-sm">Non è mai stata inviata.</p>
            )}
            {!mailReady && (
                <p className="text-sm text-muted-foreground">
                    Per inviarla va impostata la casella del negozio, in
                    Impostazioni.
                </p>
            )}
            <ul className="grid gap-3">
                {emails.map((email) => (
                    <li
                        key={email.id}
                        className="flex items-start justify-between gap-3 text-sm"
                    >
                        <p className="min-w-0">
                            <span className="block wrap-anywhere">
                                {email.recipient}
                            </span>
                            <span className="block text-xs text-muted-foreground">
                                {formatDateTime(
                                    email.sent_at ?? email.created_at,
                                )}
                                , {email.user}
                            </span>
                            {email.error && (
                                <span
                                    className={
                                        email.status === 'errore'
                                            ? 'block text-xs wrap-anywhere text-destructive'
                                            : 'block text-xs wrap-anywhere text-muted-foreground'
                                    }
                                >
                                    {email.error}
                                </span>
                            )}
                        </p>
                        <EmailStatusBadge status={email.status} />
                    </li>
                ))}
            </ul>
        </section>
    );
}
