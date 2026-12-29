import { Badge } from '@/components/ui/badge';
import { emailStatuses } from '@/lib/invoices';
import { cn } from '@/lib/utils';
import type { EmailStatus, PrintStatus, PromotionStatus } from '@/types';

const printStatuses: Record<PrintStatus, string> = {
    in_attesa: 'In attesa',
    stampata: 'Stampata',
    errore: 'Non stampata',
    annullata: 'Annullata',
};

const promotionStatuses: Record<
    PromotionStatus,
    { label: string; tone: Tone }
> = {
    non_attiva: { label: 'Non attiva', tone: 'neutral' },
    futura: { label: 'Futura', tone: 'warning' },
    in_corso: { label: 'In corso', tone: 'success' },
    finita: { label: 'Finita', tone: 'neutral' },
};

type Tone = 'success' | 'warning' | 'problem' | 'neutral';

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
                      : status === 'annullata'
                        ? 'neutral'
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

export function PromotionStatusBadge({ status }: { status: PromotionStatus }) {
    return <StatusBadge {...promotionStatuses[status]} />;
}
