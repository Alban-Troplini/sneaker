import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { MoneyField } from '@/components/money-field';
import { AmountRow, BigAmount, TillDialog } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { Warning } from '@/components/warning';
import type { TillAnswer } from '@/hooks/use-till';
import {
    centsToInput,
    formatCents,
    formatPieces,
    inputToCents,
} from '@/lib/format';
import { cartChanges, roundAmounts } from '@/lib/payments';
import type { Cart, SalePayment } from '@/types';

type Method = 'contanti' | 'carta' | 'misto';

const methods: { value: Method; label: string }[] = [
    { value: 'contanti', label: 'Contanti' },
    { value: 'carta', label: 'Carta' },
    { value: 'misto', label: 'Misto' },
];

type Props = {
    /** Il carrello di quando si è premuto Incassa: il totale mostrato non cambia da solo. */
    cart: Cart;
    /** Un avviso di chi sta fuori, per esempio una lettura ignorata. */
    notice: string | null;
    onPay: (payment: Omit<SalePayment, 'client_uuid'>) => Promise<TillAnswer>;
    onClose: () => void;
    onClosed: () => void;
};

export function TillPaymentDialog({
    cart: initial,
    notice,
    onPay,
    onClose,
    onClosed,
}: Props) {
    const [cart, setCart] = useState(initial);
    /** Il carrello di adesso, se nel frattempo è cambiato: va confermato. */
    const [changed, setChanged] = useState<Cart | null>(null);
    const [method, setMethod] = useState<Method>('contanti');
    const [card, setCard] = useState('');
    const [received, setReceived] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const locked = useRef(false);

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

    const pay = async (target: Cart) => {
        const { cardCents, cash, given, ready } = split(target.total_cents);

        // Il blocco è immediato: un doppio clic arriva prima del nuovo disegno.
        if (locked.current || !ready || cash === null || cardCents === null) {
            return;
        }

        locked.current = true;
        setSending(true);
        setError(null);

        const answer = await onPay({
            cart_id: target.id,
            total_cents: target.total_cents,
            cash_cents: cash,
            card_cents: cardCents,
            cash_received_cents: cash > 0 ? given : null,
        });

        locked.current = false;
        setSending(false);

        if (answer.ok) {
            return;
        }

        if (answer.changed && answer.state?.cart) {
            setCart(target);
            setChanged(answer.state.cart);
        } else {
            setError(answer.message);
        }
    };

    if (changed) {
        const parts = split(changed.total_cents);
        const { prices, sameItems } = cartChanges(cart, changed);

        return (
            <TillDialog
                title="Il totale è cambiato"
                description="Non è stato ancora incassato niente."
                onClose={onClose}
                onClosed={onClosed}
            >
                {(prices.length > 0 || !sameItems) && (
                    <div className="flex flex-col gap-2 rounded-lg bg-warning px-4 py-3 text-sm text-warning-foreground">
                        {!sameItems && (
                            <p>
                                Gli articoli nel carrello non sono più gli
                                stessi: controllali prima di incassare.
                            </p>
                        )}
                        {prices.map((line) => (
                            <AmountRow
                                key={line.variant_id}
                                label={`${line.name}, ${line.color} ${line.size}`}
                                amount={
                                    <>
                                        {formatCents(line.old_price_cents)} →{' '}
                                        <strong>
                                            {formatCents(line.price_cents)}
                                        </strong>
                                    </>
                                }
                            />
                        ))}
                    </div>
                )}
                <AmountRow
                    label="Prima"
                    amount={<s>{formatCents(cart.total_cents)}</s>}
                />
                <Total label="Nuovo totale" cents={changed.total_cents} />
                {method === 'misto' && parts.cash !== null && (
                    <>
                        <AmountRow
                            label="Con carta"
                            amount={formatCents(parts.cardCents ?? 0)}
                        />
                        <AmountRow
                            label="In contanti"
                            amount={formatCents(parts.cash)}
                        />
                    </>
                )}
                <Change change={parts.change} />
                {method !== 'contanti' && (
                    <p className="text-sm text-muted-foreground">
                        Se hai già usato il POS, controlla che l’importo sia
                        ancora giusto.
                    </p>
                )}
                {error && <Warning title={error} />}
                <Button
                    className="h-12 text-base"
                    disabled={sending || !parts.ready}
                    onClick={() => void pay(changed)}
                >
                    {sending && <Spinner />}
                    Incassa {formatCents(changed.total_cents)}
                </Button>
                <Button
                    variant="outline"
                    className="h-11"
                    disabled={sending}
                    onClick={() => {
                        setCart(changed);
                        setChanged(null);
                        setError(null);
                    }}
                >
                    Torna al pagamento
                </Button>
            </TillDialog>
        );
    }

    const { cash, change, cardWrong, ready } = split(cart.total_cents);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        void pay(cart);
    };

    return (
        <TillDialog title="Incasso" onClose={onClose} onClosed={onClosed}>
            <form onSubmit={submit} className="grid gap-4">
                <Total
                    label="Da pagare"
                    detail={`${formatPieces(cart.pieces)}, IVA inclusa`}
                    cents={cart.total_cents}
                />
                <ToggleGroup
                    type="single"
                    variant="outline"
                    aria-label="Metodo di pagamento"
                    className="grid grid-cols-3"
                    value={method}
                    onValueChange={(value) => {
                        if (value !== '') {
                            setMethod(value as Method);
                            setError(null);
                        }
                    }}
                >
                    {methods.map(({ value, label }) => (
                        <ToggleGroupItem
                            key={value}
                            value={value}
                            className="h-12 text-base data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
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
                                    ? `Scrivi un importo più basso di ${formatCents(cart.total_cents)}.`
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
                                                setReceived(
                                                    centsToInput(amount),
                                                )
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
                        <Change change={change} />
                    </>
                )}
                {method !== 'contanti' && (
                    <p className="text-sm text-muted-foreground">
                        Fai prima il pagamento sul POS, poi premi Incassa.
                    </p>
                )}
                {notice && <Warning title={notice} />}
                {error && <Warning title={error} />}
                <div className="grid grid-cols-[1fr_2fr] gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        className="h-12"
                        disabled={sending}
                        onClick={onClose}
                    >
                        Annulla
                    </Button>
                    <Button
                        type="submit"
                        className="h-12 text-base"
                        disabled={sending || !ready}
                    >
                        {sending && <Spinner />}
                        Incassa {formatCents(cart.total_cents)}
                    </Button>
                </div>
            </form>
        </TillDialog>
    );
}

function Total({
    label,
    detail,
    cents,
}: {
    label: string;
    detail?: string;
    cents: number;
}) {
    return (
        <div className="flex items-end justify-between gap-3">
            <p className="text-sm">
                <span className="font-medium">{label}</span>
                {detail && (
                    <span className="block text-xs text-muted-foreground">
                        {detail}
                    </span>
                )}
            </p>
            <p className="text-3xl leading-none font-bold whitespace-nowrap tabular-nums">
                {formatCents(cents)}
            </p>
        </div>
    );
}

/** Il resto, oppure quanto manca. Vuoto se non ci sono contanti da contare. */
function Change({ change }: { change: number | null }) {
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
