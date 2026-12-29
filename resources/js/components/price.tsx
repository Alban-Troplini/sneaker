import { formatCents, formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { LowestPrice as Lowest } from '@/types';

type Props = {
    price: { price_cents: number; list_price_cents: number };
    /** Il prezzo pieno sotto quello scontato, dove lo spazio è stretto. */
    stacked?: boolean;
};

/** Il prezzo da pagare e, se c'è uno sconto, quello pieno barrato. */
export function Price({
    price: { price_cents: cents, list_price_cents: full },
    stacked = false,
}: Props) {
    if (cents === full) {
        return <>{formatCents(cents)}</>;
    }

    return (
        <span
            className={cn(
                'inline-flex flex-wrap items-baseline gap-x-2 tabular-nums',
                stacked && 'flex-col-reverse items-end',
            )}
        >
            <span className="sr-only">Prezzo pieno</span>
            <s className="text-[max(0.75em,0.7rem)] font-normal whitespace-nowrap text-muted-foreground">
                {formatCents(full)}
            </s>
            <span className="sr-only">in promozione</span>
            <span className="font-semibold whitespace-nowrap text-success-foreground">
                {formatCents(cents)}
            </span>
        </span>
    );
}

/** "Prezzo più basso dei 30 giorni prima: 99,90 €". */
export function LowestPrice({ lowest }: { lowest: Lowest | null }) {
    return (
        <>
            {lowest === null
                ? 'Prima della promozione non era in vendita'
                : `${lowest.since ? `Prezzo più basso dal ${formatDate(lowest.since)}` : 'Prezzo più basso dei 30 giorni prima'}: ${formatCents(lowest.cents)}`}
        </>
    );
}
