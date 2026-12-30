import { t } from '@/lib/i18n';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

type Props = {
    trigger: ReactNode;
    title: string;
    description: string;
    confirmLabel: string;
    /** Da cambiare quando anche l'azione si chiama "Annulla". */
    cancelLabel?: string;
    destructive?: boolean;
    onConfirm: () => void;
};

export function ConfirmDialog({
    trigger,
    title,
    description,
    confirmLabel,
    cancelLabel = t('Annulla'),
    destructive = false,
    onConfirm,
}: Props) {
    return (
        <Dialog>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">{cancelLabel}</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button
                            variant={destructive ? 'destructive' : 'default'}
                            onClick={() => onConfirm()}
                        >
                            {confirmLabel}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
