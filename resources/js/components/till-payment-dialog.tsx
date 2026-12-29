import { FileText, Mail, Pencil, Printer, ReceiptText } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { CustomerFields, focusFirstError } from '@/components/customer-fields';
import { MoneyField } from '@/components/money-field';
import { emailDetail, OptionRow } from '@/components/option-row';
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
import { emptyCustomer, invoicingProblem } from '@/lib/invoices';
import { cartChanges, roundAmounts } from '@/lib/payments';
import type {
    Cart,
    CustomerData,
    CustomerForm,
    InvoiceDelivery,
    Invoicing,
    SalePayment,
} from '@/types';

type Method = 'contanti' | 'carta' | 'misto';

const choice =
    'h-12 text-base data-[state=on]:bg-primary data-[state=on]:text-primary-foreground';

const methods: { value: Method; label: string }[] = [
    { value: 'contanti', label: 'Contanti' },
    { value: 'carta', label: 'Carta' },
    { value: 'misto', label: 'Misto' },
];

/** Il cliente già controllato dal server. */
type ReadyCustomer = { data: CustomerData; name: string };

/** Cosa manda la finestra: con il cliente si fa la fattura. */
export type TillPayment = Omit<SalePayment, 'client_uuid'> &
    Partial<InvoiceDelivery> & { customer?: CustomerData };

type Props = {
    /** Il carrello di quando si è premuto Incassa: il totale mostrato non cambia da solo. */
    cart: Cart;
    /** Un avviso di chi sta fuori, per esempio una lettura ignorata. */
    notice: string | null;
    /** Vuota per chi non può emettere fatture. */
    invoicing: Invoicing | null;
    onPay: (payment: TillPayment) => Promise<TillAnswer>;
    onCheckCustomer: (form: CustomerForm) => Promise<TillAnswer>;
    onClose: () => void;
    onClosed: () => void;
};

export function TillPaymentDialog({
    cart: initial,
    notice,
    invoicing,
    onPay,
    onCheckCustomer,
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
    const [customer, setCustomer] = useState<ReadyCustomer | null>(null);
    /** Quello che si sta scrivendo; vuoto se si guarda il pagamento. */
    const [editing, setEditing] = useState(false);
    const [form, setForm] = useState(emptyCustomer);
    const [invoice, setInvoice] = useState(false);
    const [delivery, setDelivery] = useState<InvoiceDelivery>({
        print_invoice: true,
        print_receipt: false,
        email_invoice: true,
    });
    const canEmail =
        invoicing?.mail_ready === true && Boolean(customer?.data.email);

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
            ...(invoice && customer
                ? {
                      ...delivery,
                      email_invoice: delivery.email_invoice && canEmail,
                      customer: customer.data,
                  }
                : {}),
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

    if (editing) {
        return (
            <CustomerDialog
                form={form}
                onChange={setForm}
                onCheck={onCheckCustomer}
                onReady={(ready) => {
                    setCustomer(ready);
                    setInvoice(true);
                    setEditing(false);
                }}
                // Senza un cliente già controllato si torna alla ricevuta.
                onBack={() => setEditing(false)}
                onClose={onClose}
                onClosed={onClosed}
            />
        );
    }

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
                {invoicing && (
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        aria-label="Documento"
                        className="grid grid-cols-2"
                        value={invoice ? 'fattura' : 'ricevuta'}
                        onValueChange={(value) => {
                            const problem = invoicingProblem(invoicing);

                            if (value === 'ricevuta') {
                                setInvoice(false);
                                setError(null);
                            } else if (value === 'fattura' && problem) {
                                setError(problem);
                            } else if (value === 'fattura') {
                                setError(null);
                                setInvoice(customer !== null);
                                setEditing(customer === null);
                            }
                        }}
                    >
                        <ToggleGroupItem value="ricevuta" className={choice}>
                            <ReceiptText aria-hidden="true" />
                            Ricevuta
                        </ToggleGroupItem>
                        <ToggleGroupItem value="fattura" className={choice}>
                            <FileText aria-hidden="true" />
                            Fattura
                        </ToggleGroupItem>
                    </ToggleGroup>
                )}
                {invoicing && invoice && customer && (
                    <InvoiceOptions
                        customer={customer}
                        delivery={delivery}
                        canEmail={canEmail}
                        mailReady={invoicing.mail_ready}
                        onEdit={() => setEditing(true)}
                        onChange={(change) =>
                            setDelivery((current) => ({
                                ...current,
                                ...change,
                            }))
                        }
                    />
                )}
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
                            className={choice}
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

type CustomerDialogProps = {
    form: CustomerForm;
    onChange: (form: CustomerForm) => void;
    onCheck: (form: CustomerForm) => Promise<TillAnswer>;
    onReady: (customer: ReadyCustomer) => void;
    onBack: () => void;
    onClose: () => void;
    onClosed: () => void;
};

/** I dati del cliente: si torna al pagamento solo quando il server li accetta. */
function CustomerDialog({
    form,
    onChange,
    onCheck,
    onReady,
    onBack,
    onClose,
    onClosed,
}: CustomerDialogProps) {
    const element = useRef<HTMLFormElement>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [problem, setProblem] = useState<string | null>(null);
    const [checking, setChecking] = useState(false);

    const check = async (event: FormEvent) => {
        event.preventDefault();
        setChecking(true);
        const answer = await onCheck(form);
        setChecking(false);

        if (answer.ok && answer.data.customer) {
            onReady({
                data: answer.data.customer,
                name: answer.data.customer_name ?? '',
            });
        } else if (!answer.ok) {
            const wrong = Object.keys(answer.errors).length > 0;
            setErrors(answer.errors);
            setProblem(wrong ? null : answer.message);
            focusFirstError(element.current);
        }
    };

    return (
        <TillDialog
            title="Dati del cliente"
            description="Si salvano solo in questa fattura."
            onClose={onClose}
            onClosed={onClosed}
        >
            <form
                ref={element}
                onSubmit={(event) => void check(event)}
                className="grid gap-4"
                noValidate
            >
                <CustomerFields
                    value={form}
                    errors={errors}
                    onChange={(field, value) => {
                        onChange({ ...form, [field]: value });
                        // Cambiando tipo di cliente cambiano anche le regole.
                        setErrors(
                            field === 'kind'
                                ? {}
                                : Object.fromEntries(
                                      Object.entries(errors).filter(
                                          ([name]) => name !== field,
                                      ),
                                  ),
                        );
                    }}
                />
                {problem && <Warning title={problem} />}
                <div className="grid grid-cols-[1fr_2fr] gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        className="h-12"
                        disabled={checking}
                        onClick={onBack}
                    >
                        Indietro
                    </Button>
                    <Button
                        type="submit"
                        className="h-12 text-base"
                        disabled={checking}
                    >
                        {checking && <Spinner />}
                        Continua
                    </Button>
                </div>
            </form>
        </TillDialog>
    );
}

type InvoiceOptionsProps = {
    customer: ReadyCustomer;
    delivery: InvoiceDelivery;
    canEmail: boolean;
    mailReady: boolean;
    onEdit: () => void;
    onChange: (change: Partial<InvoiceDelivery>) => void;
};

/** A chi va la fattura e cosa farne appena incassato. */
function InvoiceOptions({
    customer: { data, name },
    delivery,
    canEmail,
    mailReady,
    onEdit,
    onChange,
}: InvoiceOptionsProps) {
    return (
        <>
            <div className="flex items-center gap-3 rounded-lg border bg-muted/50 py-2 pr-2 pl-4">
                <p className="min-w-0 flex-1 text-sm">
                    <span className="block font-medium wrap-anywhere">
                        {name}
                    </span>
                    <span className="block text-xs wrap-anywhere text-muted-foreground">
                        {data.vat_number
                            ? `P. IVA ${data.vat_number}`
                            : `C.F. ${data.tax_code}`}{' '}
                        · {data.city} ({data.province})
                    </span>
                </p>
                <Button
                    type="button"
                    variant="outline"
                    className="h-11"
                    onClick={onEdit}
                >
                    <Pencil />
                    Modifica
                </Button>
            </div>
            <div className="grid gap-2 sm:grid-cols-2">
                <OptionRow
                    label="Stampa"
                    detail="Fattura in A4"
                    icon={<Printer />}
                    checked={delivery.print_invoice}
                    onChange={(checked) => onChange({ print_invoice: checked })}
                />
                <OptionRow
                    label="Invia per email"
                    detail={emailDetail(data.email, mailReady)}
                    icon={<Mail />}
                    checked={delivery.email_invoice && canEmail}
                    disabled={!canEmail}
                    onChange={(checked) => onChange({ email_invoice: checked })}
                />
            </div>
            <OptionRow
                label="Stampa anche la ricevuta"
                icon={<ReceiptText />}
                checked={delivery.print_receipt}
                onChange={(checked) => onChange({ print_receipt: checked })}
            />
        </>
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
