import { t } from '@/lib/i18n';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatCents, formatDayAndTime, formatPieces } from '@/lib/format';
import type { SuspendedCart } from '@/types';

type Props = {
    carts: SuspendedCart[];
    /** Se c'è già un carrello aperto, riprendendone un altro va in sospeso. */
    hasCart: boolean;
    busy: boolean;
    onOpen: () => void;
    onResume: (cartId: number) => Promise<boolean>;
};

export function TillSuspendedDialog({
    carts,
    hasCart,
    busy,
    onOpen,
    onResume,
}: Props) {
    const [open, setOpen] = useState(false);

    const change = (next: boolean) => {
        setOpen(next);

        if (next) {
            onOpen();
        }
    };

    return (
        <Dialog open={open} onOpenChange={change}>
            <DialogTrigger asChild>
                <Button variant="outline" className="h-11">
                    {t('Sospesi')}
                    <Badge variant={carts.length > 0 ? 'default' : 'secondary'}>
                        {carts.length}
                    </Badge>
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto max-md:top-auto max-md:bottom-0 max-md:max-w-full max-md:translate-y-0 max-md:rounded-b-none">
                <DialogTitle>{t('Carrelli sospesi')}</DialogTitle>
                <DialogDescription>
                    {t('Si riprendono da tutte le casse.')}
                    {hasCart &&
                        carts.length > 0 &&
                        ` ${t('Se ne riprendi uno, quello aperto adesso va in sospeso da solo.')}`}
                </DialogDescription>
                {carts.length === 0 ? (
                    <p className="py-6 text-center text-sm">
                        {t('Nessun carrello in sospeso.')}
                    </p>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {carts.map((cart) => (
                            <li
                                key={cart.id}
                                className="flex items-center gap-3 rounded-xl border p-3"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">
                                        {formatDayAndTime(cart.suspended_at)}
                                    </p>
                                    <p className="text-xs wrap-anywhere text-muted-foreground">
                                        {cart.user} · {cart.register} ·{' '}
                                        {formatPieces(cart.pieces)}
                                    </p>
                                    <p className="font-semibold tabular-nums">
                                        {formatCents(cart.total_cents)}
                                    </p>
                                </div>
                                <Button
                                    variant="outline"
                                    className="h-11"
                                    disabled={busy}
                                    onClick={() =>
                                        void onResume(cart.id).then(() =>
                                            setOpen(false),
                                        )
                                    }
                                >
                                    {t('Riprendi')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </DialogContent>
        </Dialog>
    );
}
