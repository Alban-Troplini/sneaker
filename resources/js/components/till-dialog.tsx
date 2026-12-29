import type { ReactNode } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

type Props = {
    title: string;
    description?: string;
    onClose: () => void;
    /** Dove va il cursore quando si chiude. */
    onClosed: () => void;
    children: ReactNode;
};

/**
 * Una finestra della cassa: al centro su PC e tablet, a tutto schermo su
 * telefono, dove la tastiera coprirebbe il fondo.
 */
export function TillDialog({
    title,
    description,
    onClose,
    onClosed,
    children,
}: Props) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className="max-h-svh overflow-y-auto max-md:h-svh max-md:max-w-full max-md:content-start max-md:rounded-none max-md:border-0 max-md:p-4"
                {...(description ? {} : { 'aria-describedby': undefined })}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    onClosed();
                }}
            >
                <DialogTitle className="pr-10 leading-7">{title}</DialogTitle>
                {description && (
                    <DialogDescription className="-mt-2">
                        {description}
                    </DialogDescription>
                )}
                {children}
            </DialogContent>
        </Dialog>
    );
}

type AmountProps = {
    label: string;
    amount: string;
    tone?: 'success' | 'warning' | 'neutral';
};

/** Un importo da vedere a colpo d'occhio, come il resto. */
export function BigAmount({ label, amount, tone = 'neutral' }: AmountProps) {
    return (
        <p
            className={cn(
                'flex items-center justify-between gap-3 rounded-lg px-4 py-3',
                tone === 'success' && 'bg-success text-success-foreground',
                tone === 'warning' && 'bg-warning text-warning-foreground',
                tone === 'neutral' && 'bg-muted',
            )}
        >
            <span className="font-semibold">{label}</span>
            <span className="text-2xl font-bold whitespace-nowrap tabular-nums">
                {amount}
            </span>
        </p>
    );
}

/** Una riga con un importo a destra. */
export function AmountRow({
    label,
    amount,
    strong = false,
}: {
    label: ReactNode;
    amount: ReactNode;
    strong?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex items-baseline justify-between gap-3 text-sm',
                strong && 'font-semibold',
            )}
        >
            <span className="min-w-0 wrap-anywhere">{label}</span>
            <span className="whitespace-nowrap tabular-nums">{amount}</span>
        </div>
    );
}
