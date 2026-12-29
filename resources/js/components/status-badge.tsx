import { Badge } from '@/components/ui/badge';
import { emailStatuses } from '@/lib/invoices';
import { cn } from '@/lib/utils';
import type { EmailStatus, PrintStatus } from '@/types';

const printStatuses: Record<PrintStatus, string> = {
    in_attesa: 'In attesa',
    stampata: 'Stampata',
    errore: 'Non stampata',
};

type Tone = 'success' | 'warning' | 'problem';

function StatusBadge({ label, tone }: { label: string; tone: Tone }) {
    return (
        <Badge
            variant="outline"
            className={cn(
                tone === 'success' &&
                    'border-transparent bg-success text-success-foreground',
                tone === 'warning' &&
                    'border-transparent bg-warning text-warning-foreground',
                tone === 'problem' && 'border-destructive/40 text-destructive',
            )}
        >
            {label}
        </Badge>
    );
}

/** Non è stata chiesta: un trattino, letto per intero da chi non vede. */
function Never({ label }: { label: string }) {
    return (
        <span className="text-muted-foreground">
            <span aria-hidden="true">–</span>
            <span className="sr-only">{label}</span>
        </span>
    );
}

export function PrintStatusBadge({ status }: { status: PrintStatus | null }) {
    if (status === null) {
        return <Never label="Mai stampata" />;
    }

    return (
        <StatusBadge
            label={printStatuses[status]}
            tone={
                status === 'stampata'
                    ? 'success'
                    : status === 'errore'
                      ? 'problem'
                      : 'warning'
            }
        />
    );
}

export function EmailStatusBadge({ status }: { status: EmailStatus | null }) {
    if (status === null) {
        return <Never label="Mai inviata" />;
    }

    return (
        <StatusBadge
            label={emailStatuses[status]}
            tone={
                status === 'inviata'
                    ? 'success'
                    : status === 'errore'
                      ? 'problem'
                      : 'warning'
            }
        />
    );
}
