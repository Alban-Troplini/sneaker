import { useState } from 'react';
import { MoneyField } from '@/components/money-field';
import { AmountRow, BigAmount } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { centsToInput, formatCents, inputToCents } from '@/lib/format';
import { roundAmounts } from '@/lib/payments';

type Method = 'contanti' | 'carta' | 'misto';

export const paymentChoice =
    'h-12 text-base data-[state=on]:bg-primary data-[state=on]:text-primary-foreground';

const methods: { value: Method; label: string }[] = [
    { value: 'contanti', label: 'Contanti' },
    { value: 'carta', label: 'Carta' },
    { value: 'misto', label: 'Misto' },
];

/** Come paga il cliente: ciò che è scritto e come divide un totale. */
export function usePayment() {
    const [method, setMethod] = useState<Method>('contanti');
    const [card, setCard] = useState('');
    const [received, setReceived] = useState('');

    /** Come si divide un totale con ciò che è scritto adesso; null se non basta. */
    const split = (total: number) => {
        const cardCents =
            method === 'contanti'
                ? 0
                : method === 'carta'
                  ? total
                  : inputToCents(card);
        const mixed = method === 'misto';
        const cardWrong =
            cardCents === null ||
            (mixed && (cardCents <= 0 || cardCents >= total));
        const cash = cardWrong ? null : total - cardCents;
        const given = inputToCents(received);
        const change =
            cash === null || cash === 0 || given === null ? null : given - cash;

        return {
            cardCents,
            cash,
            given,
            change,
            cardWrong: cardWrong && card.trim() !== '',
            ready: cash === 0 || (change !== null && change >= 0),
        };
    };

    return { method, setMethod, card, setCard, received, setReceived, split };
}

type Props = {
    total: number;
    payment: ReturnType<typeof usePayment>;
    /** Il pulsante da premere dopo il POS. */
    confirm: string;
    onMethodChange?: () => void;
};

/** Metodo, importi e resto. */
export function PaymentFields({
    total,
    payment: { method, setMethod, card, setCard, received, setReceived, split },
    confirm,
    onMethodChange,
}: Props) {
    const { cash, change, cardWrong } = split(total);

    return (
        <>
            <ToggleGroup
                type="single"
                variant="outline"
                aria-label="Metodo di pagamento"
                className="grid grid-cols-3"
                value={method}
                onValueChange={(value) => {
                    if (value !== '') {
                        setMethod(value as Method);
                        onMethodChange?.();
                    }
                }}
            >
                {methods.map(({ value, label }) => (
                    <ToggleGroupItem
                        key={value}
                        value={value}
                        className={paymentChoice}
                    >
                        {label}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
            {method === 'misto' && (
                <>
                    <MoneyField
                        key="card"
                        label="Con carta"
                        autoFocus
                        value={card}
                        onChange={setCard}
                        error={
                            cardWrong
                                ? `Scrivi un importo più basso di ${formatCents(total)}.`
                                : undefined
                        }
                    />
                    <AmountRow
                        strong
                        label="In contanti"
                        amount={cash === null ? '–' : formatCents(cash)}
                    />
                </>
            )}
            {method !== 'carta' && (
                <>
                    <MoneyField
                        key={`received-${method}`}
                        label="Contanti ricevuti"
                        autoFocus={method === 'contanti'}
                        value={received}
                        onChange={setReceived}
                    />
                    {cash !== null && cash > 0 && (
                        <div className="grid auto-cols-fr grid-flow-col gap-2">
                            {[cash, ...roundAmounts(cash)].map(
                                (amount, index) => (
                                    <Button
                                        key={amount}
                                        type="button"
                                        variant="outline"
                                        className="h-11 px-1 tabular-nums"
                                        onClick={() =>
                                            setReceived(centsToInput(amount))
                                        }
                                    >
                                        {index === 0
                                            ? 'Esatti'
                                            : `${amount / 100} €`}
                                    </Button>
                                ),
                            )}
                        </div>
                    )}
                    <PaymentChange change={change} />
                </>
            )}
            {method !== 'contanti' && (
                <p className="text-sm text-muted-foreground">
                    Fai prima il pagamento sul POS, poi premi {confirm}.
                </p>
            )}
        </>
    );
}

/** Il resto, oppure quanto manca. Vuoto se non ci sono contanti da contare. */
export function PaymentChange({ change }: { change: number | null }) {
    if (change === null) {
        return null;
    }

    return change < 0 ? (
        <BigAmount
            label="Mancano"
            amount={formatCents(-change)}
            tone="warning"
        />
    ) : (
        <BigAmount
            label="Resto da dare"
            amount={formatCents(change)}
            tone="success"
        />
    );
}
