import { useState } from 'react';
import { BigAmount, TillDialog } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { TillAnswer } from '@/hooks/use-till';
import { formatCents } from '@/lib/format';
import { describePayments } from '@/lib/payments';
import type { SaleResult } from '@/types';

type Props = {
    result: SaleResult;
    onReprint: (saleId: number) => Promise<TillAnswer>;
    onClose: () => void;
    onClosed: () => void;
};

/** Dopo l'incasso: il resto da dare e com'è andata la stampa. */
export function TillSaleDialog({
    result: { sale, receipt: first },
    onReprint,
    onClose,
    onClosed,
}: Props) {
    const [receipt, setReceipt] = useState(first);
    const [printing, setPrinting] = useState(false);

    const reprint = async () => {
        setPrinting(true);
        const answer = await onReprint(sale.id);
        setPrinting(false);
        setReceipt(
            answer.ok && answer.data.receipt
                ? answer.data.receipt
                : {
                      ...receipt,
                      problem: answer.ok ? null : answer.message,
                  },
        );
    };

    const button = (
        <Button
            variant="outline"
            className="h-11"
            disabled={printing}
            onClick={() => void reprint()}
        >
            {printing && <Spinner />}
            Ristampa
        </Button>
    );

    return (
        <TillDialog
            title="Vendita registrata"
            description={`${sale.code} · ${formatCents(sale.total_cents)} · ${describePayments(
                [
                    ...(sale.has_cash ? (['contanti'] as const) : []),
                    ...(sale.has_card ? (['carta'] as const) : []),
                ],
            )}`}
            onClose={onClose}
            onClosed={onClosed}
        >
            {sale.has_cash && (
                <BigAmount
                    label="Resto da dare"
                    amount={formatCents(sale.change_cents)}
                    tone="success"
                />
            )}
            <div role="status" className="grid gap-3">
                {receipt.problem === null ? (
                    <div className="flex items-center justify-between gap-3">
                        <p className="text-sm">
                            Ricevuta mandata alla stampante
                        </p>
                        {button}
                    </div>
                ) : (
                    <>
                        <div className="rounded-lg bg-warning px-4 py-3 text-sm wrap-anywhere text-warning-foreground">
                            <p className="font-semibold">
                                Ricevuta non stampata
                            </p>
                            <p>{receipt.problem}</p>
                            <p>
                                La vendita è salva: puoi ristampare adesso o più
                                tardi da Vendite.
                            </p>
                        </div>
                        {button}
                    </>
                )}
            </div>
            <Button className="h-12 text-base" autoFocus onClick={onClose}>
                Nuova vendita
            </Button>
        </TillDialog>
    );
}
