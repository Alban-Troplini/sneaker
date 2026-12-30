import { t } from '@/lib/i18n';
import { FileText, Mail, Printer } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { MoneyField } from '@/components/money-field';
import { OptionRow } from '@/components/option-row';
import { PaymentFields, usePayment } from '@/components/payment-fields';
import { AmountRow, BigAmount, TillDialog } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Warning } from '@/components/warning';
import { centsToInput, formatCents, inputToCents } from '@/lib/format';
import { proposeRefund } from '@/lib/returns';
import type { ReturnableSale, ReturnRequest } from '@/types';

/** Il denaro che passa di mano e cosa fare della nota di credito. */
export type ReturnSettlement = Pick<
    ReturnRequest,
    | 'cash_cents'
    | 'card_cents'
    | 'cash_received_cents'
    | 'print_note'
    | 'email_note'
>;

type Props = {
    sale: ReturnableSale;
    returnCents: number;
    /** Vuoto se non è un cambio. */
    newCents: number | null;
    /** I contanti che risultano nel cassetto. */
    drawerCents: number;
    mailReady: boolean;
    /** Restituisce perché non è riuscito; null se è andata. */
    onConfirm: (settlement: ReturnSettlement) => Promise<string | null>;
    onClose: () => void;
    onClosed: () => void;
};

/** L'ultimo passo: cosa paga o riceve il cliente. */
export function ReturnConfirmDialog({
    sale,
    returnCents,
    newCents,
    drawerCents,
    mailReady,
    onConfirm,
    onClose,
    onClosed,
}: Props) {
    const difference = (newCents ?? 0) - returnCents;
    const refund = Math.max(0, -difference);
    const toPay = Math.max(0, difference);
    const proposal = proposeRefund(refund, sale.refundable);
    const payment = usePayment();
    const [card, setCard] = useState(centsToInput(proposal.card));
    const [printNote, setPrintNote] = useState(true);
    const [emailNote, setEmailNote] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const locked = useRef(false);

    const canEmail = mailReady && sale.invoice?.has_email === true;
    const paying = payment.split(toPay);
    const cardBack = inputToCents(card);
    const cardWrong =
        cardBack === null || cardBack < proposal.min || cardBack > proposal.max;
    const cashBack = cardWrong ? null : refund - cardBack;
    const ready =
        difference > 0 ? paying.ready : difference === 0 || !cardWrong;
    const action =
        difference > 0
            ? t('Incassa :amount', { amount: formatCents(toPay) })
            : difference < 0
              ? t('Rimborsa :amount', { amount: formatCents(refund) })
              : t('Conferma il cambio');

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        // Il blocco è immediato: un doppio clic arriva prima del nuovo disegno.
        if (locked.current || !ready) {
            return;
        }

        locked.current = true;
        setSending(true);
        setError(null);

        const problem = await onConfirm({
            cash_cents: difference > 0 ? (paying.cash ?? 0) : (cashBack ?? 0),
            card_cents:
                difference > 0
                    ? (paying.cardCents ?? 0)
                    : difference < 0
                      ? (cardBack ?? 0)
                      : 0,
            cash_received_cents:
                difference > 0 && (paying.cash ?? 0) > 0 ? paying.given : null,
            print_note: sale.invoice !== null && printNote,
            email_note: canEmail && emailNote,
        });

        // Se è andata si resta bloccati: la pagina sta per cambiare.
        if (problem !== null) {
            locked.current = false;
            setSending(false);
            setError(problem);
        }
    };

    return (
        <TillDialog
            title={newCents === null ? t('Rimborso') : t('Cambio')}
            description={t('Dopo la conferma il reso non si può più cambiare.')}
            onClose={onClose}
            onClosed={onClosed}
        >
            <form
                onSubmit={(event) => void submit(event)}
                className="grid gap-4"
            >
                <div className="grid gap-2">
                    <AmountRow
                        label={t('Valore del reso')}
                        amount={formatCents(returnCents)}
                    />
                    {newCents !== null && (
                        <AmountRow
                            label={t('Nuovi articoli')}
                            amount={formatCents(newCents)}
                        />
                    )}
                </div>
                <BigAmount
                    label={
                        difference > 0
                            ? t('Il cliente paga')
                            : difference < 0
                              ? t('Il cliente riceve')
                              : t('Alla pari')
                    }
                    amount={formatCents(Math.abs(difference))}
                    tone={difference < 0 ? 'warning' : 'success'}
                />
                {difference > 0 && (
                    <PaymentFields
                        total={toPay}
                        payment={payment}
                        confirm={t('Incassa')}
                        onMethodChange={() => setError(null)}
                    />
                )}
                {difference < 0 && (
                    <>
                        {proposal.min === proposal.max ? (
                            proposal.card > 0 && (
                                <AmountRow
                                    strong
                                    label={t('Su carta')}
                                    amount={formatCents(proposal.card)}
                                />
                            )
                        ) : (
                            <MoneyField
                                label={t('Su carta')}
                                hint={t(
                                    'Prima sulla carta, il resto in contanti. Puoi cambiare.',
                                )}
                                value={card}
                                onChange={setCard}
                                error={
                                    cardWrong
                                        ? t(
                                              'Scrivi un importo da :min a :max: si rimborsa come ha pagato il cliente.',
                                              {
                                                  min: formatCents(
                                                      proposal.min,
                                                  ),
                                                  max: formatCents(
                                                      proposal.max,
                                                  ),
                                              },
                                          )
                                        : undefined
                                }
                            />
                        )}
                        {proposal.min < refund && (
                            <AmountRow
                                strong
                                label={t('In contanti')}
                                amount={
                                    cashBack === null
                                        ? '–'
                                        : formatCents(cashBack)
                                }
                            />
                        )}
                        {cashBack !== null && cashBack > drawerCents && (
                            <p className="rounded-lg bg-warning px-4 py-3 text-sm text-warning-foreground">
                                {t(
                                    'Nel cassetto risultano :amount: controlla che i contanti bastino.',
                                    { amount: formatCents(drawerCents) },
                                )}
                            </p>
                        )}
                        {cardBack !== null && cardBack > 0 && (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    'Fai prima il rimborso sul POS, poi premi Rimborsa.',
                                )}
                            </p>
                        )}
                    </>
                )}
                {sale.invoice && (
                    <div className="grid gap-2">
                        <p className="flex items-center gap-2 text-sm">
                            <FileText
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {t(
                                'Si crea la nota di credito della fattura :number.',
                                { number: sale.invoice.label },
                            )}
                        </p>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <OptionRow
                                label={t('Stampa la nota')}
                                detail={t('In A4')}
                                icon={<Printer />}
                                checked={printNote}
                                onChange={setPrintNote}
                            />
                            <OptionRow
                                label={t('Invia per email')}
                                detail={
                                    !mailReady
                                        ? t(
                                              'La casella del negozio non è impostata.',
                                          )
                                        : sale.invoice.has_email
                                          ? t('All’indirizzo della fattura')
                                          : t('Nella fattura non c’è l’email.')
                                }
                                icon={<Mail />}
                                checked={canEmail && emailNote}
                                disabled={!canEmail}
                                onChange={setEmailNote}
                            />
                        </div>
                    </div>
                )}
                {error && <Warning title={error} />}
                <div className="grid grid-cols-[1fr_2fr] gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        className="h-12"
                        disabled={sending}
                        onClick={onClose}
                    >
                        {t('Annulla')}
                    </Button>
                    <Button
                        type="submit"
                        className="h-12 text-base"
                        disabled={sending || !ready}
                    >
                        {sending && <Spinner />}
                        {action}
                    </Button>
                </div>
            </form>
        </TillDialog>
    );
}
