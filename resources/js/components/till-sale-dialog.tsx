import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { FormField } from '@/components/form-field';
import { BigAmount, TillDialog } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { TillAnswer } from '@/hooks/use-till';
import { formatCents } from '@/lib/format';
import { describePayments } from '@/lib/payments';
import { show as showSale } from '@/routes/sales';
import type { InvoiceResult, SaleResult } from '@/types';

type Props = {
    result: SaleResult;
    /** Vero se si è chiesta la fattura, anche se poi non c'è. */
    wantedInvoice: boolean;
    mailReady: boolean;
    onReprint: (saleId: number) => Promise<TillAnswer>;
    onReprintInvoice: (saleId: number) => Promise<TillAnswer>;
    onSendInvoice: (saleId: number, recipient: string) => Promise<TillAnswer>;
    onClose: () => void;
    onClosed: () => void;
};

/** Dopo l'incasso: il resto da dare e com'è andata con i documenti. */
export function TillSaleDialog({
    result: { sale, receipt: first, invoice },
    wantedInvoice,
    mailReady,
    onReprint,
    onReprintInvoice,
    onSendInvoice,
    onClose,
    onClosed,
}: Props) {
    const [receipt, setReceipt] = useState(first);

    const reprint = async () => {
        const answer = await onReprint(sale.id);
        setReceipt(
            answer.ok && answer.data.receipt
                ? answer.data.receipt
                : {
                      printer: receipt?.printer ?? null,
                      problem: answer.ok ? null : answer.message,
                  },
        );
    };

    return (
        <TillDialog
            title={t('Vendita registrata')}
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
                    label={t('Resto da dare')}
                    amount={formatCents(sale.change_cents)}
                    tone="success"
                />
            )}
            <div role="status" className="grid gap-3">
                {wantedInvoice && invoice === null && (
                    <Notice
                        title={t(
                            'Questa vendita era già registrata con la ricevuta',
                        )}
                    >
                        <p>
                            {t(
                                'La fattura si può fare oggi, dalla pagina della vendita.',
                            )}
                        </p>
                        <Link
                            href={showSale(sale.id)}
                            className="inline-flex min-h-11 items-center underline underline-offset-4"
                        >
                            {t('Apri la vendita')}
                        </Link>
                    </Notice>
                )}
                {invoice && (
                    <InvoiceOutcome
                        first={invoice}
                        mailReady={mailReady}
                        onReprint={() => onReprintInvoice(sale.id)}
                        onSend={(recipient) =>
                            onSendInvoice(sale.id, recipient)
                        }
                    />
                )}
                {receipt && (
                    <Outcome
                        done={t('Ricevuta mandata alla stampante')}
                        failed={t('Ricevuta non stampata')}
                        problem={receipt.problem}
                        hint={t(
                            'La vendita è salva: puoi ristampare adesso o più tardi da Vendite.',
                        )}
                        action={t('Ristampa')}
                        onAction={reprint}
                    />
                )}
            </div>
            <Button className="h-12 text-base" autoFocus onClick={onClose}>
                {t('Nuova vendita')}
            </Button>
        </TillDialog>
    );
}

type InvoiceOutcomeProps = {
    first: InvoiceResult;
    mailReady: boolean;
    onReprint: () => Promise<TillAnswer>;
    onSend: (recipient: string) => Promise<TillAnswer>;
};

/** La fattura è già salva: qui si vede com'è andata con stampa ed email. */
function InvoiceOutcome({
    first,
    mailReady,
    onReprint,
    onSend,
}: InvoiceOutcomeProps) {
    const [invoice, setInvoice] = useState(first);
    const [writing, setWriting] = useState(false);
    const { print, sending } = invoice;

    const reprint = async () => {
        const answer = await onReprint();
        const next = answer.ok ? answer.data.invoice : null;
        setInvoice((current) => ({
            ...current,
            print: next?.print ?? {
                printer: null,
                problem: answer.ok ? null : answer.message,
            },
        }));
    };

    const send = async (recipient: string): Promise<string | null> => {
        const answer = await onSend(recipient);

        if (!answer.ok) {
            return answer.message;
        }

        const next = answer.data.invoice?.sending ?? null;

        if (next?.problem && next.status !== 'in_attesa') {
            return next.problem;
        }

        setInvoice((current) => ({ ...current, sending: next }));
        setWriting(false);

        return null;
    };

    const failed = sending?.problem && sending.status !== 'in_attesa';

    return (
        <>
            <div className="rounded-lg border px-4 py-3">
                <p className="font-semibold">
                    {t('Fattura :number', { number: invoice.label })}
                </p>
                <p className="text-sm wrap-anywhere text-muted-foreground">
                    {invoice.customer}
                </p>
            </div>
            <Outcome
                done={
                    print === null
                        ? t('Fattura non stampata, come richiesto')
                        : t('Fattura mandata alla stampante')
                }
                failed={t('Fattura non stampata')}
                problem={print?.problem ?? null}
                hint={t(
                    'La fattura è salva: puoi ristamparla adesso o più tardi da Vendite.',
                )}
                action={print === null ? t('Stampa') : t('Ristampa')}
                onAction={reprint}
            />
            {writing ? (
                <SendForm
                    email={sending?.recipient ?? invoice.email ?? ''}
                    onSend={send}
                    onCancel={() => setWriting(false)}
                />
            ) : (
                mailReady && (
                    <Outcome
                        done={
                            sending === null
                                ? t('Email non inviata')
                                : sending.status === 'inviata'
                                  ? t('Email inviata a :email', {
                                        email: sending.recipient ?? '',
                                    })
                                  : t(
                                        'Email per :email in coda: parte da sola',
                                        { email: sending.recipient ?? '' },
                                    )
                        }
                        failed={t('Email non inviata')}
                        problem={failed ? sending.problem : null}
                        hint={t(
                            'La fattura è salva: puoi inviarla adesso o più tardi da Vendite.',
                        )}
                        action={sending === null ? t('Invia') : t('Reinvia')}
                        onAction={() => setWriting(true)}
                    />
                )
            )}
        </>
    );
}

function SendForm({
    email,
    onSend,
    onCancel,
}: {
    email: string;
    onSend: (recipient: string) => Promise<string | null>;
    onCancel: () => void;
}) {
    const [recipient, setRecipient] = useState(email);
    const [problem, setProblem] = useState<string | null>(null);
    const [sending, setSending] = useState(false);

    const send = async (event: FormEvent) => {
        event.preventDefault();
        setSending(true);
        const refused = await onSend(recipient);

        // Se è andata, il modulo non c'è già più.
        if (refused !== null) {
            setSending(false);
            setProblem(refused);
        }
    };

    return (
        <form
            onSubmit={(event) => void send(event)}
            className="grid gap-3 rounded-lg border p-4"
            noValidate
        >
            <FormField
                id="till-invoice-email"
                label={t('Invia la fattura a')}
                error={problem ?? undefined}
            >
                <Input
                    id="till-invoice-email"
                    type="email"
                    inputMode="email"
                    autoComplete="off"
                    autoFocus
                    className="h-11"
                    value={recipient}
                    aria-invalid={problem ? true : undefined}
                    onChange={(event) => setRecipient(event.target.value)}
                />
            </FormField>
            <div className="grid grid-cols-2 gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="h-11"
                    disabled={sending}
                    onClick={onCancel}
                >
                    {t('Annulla')}
                </Button>
                <Button type="submit" className="h-11" disabled={sending}>
                    {sending && <Spinner />}
                    {t('Invia')}
                </Button>
            </div>
        </form>
    );
}

type OutcomeProps = {
    done: string;
    failed: string;
    problem: string | null;
    hint: string;
    action: string;
    onAction: () => Promise<void> | void;
};

/** Un documento riuscito, su una riga, oppure il problema e come rimediare. */
function Outcome({
    done,
    failed,
    problem,
    hint,
    action,
    onAction,
}: OutcomeProps) {
    const [working, setWorking] = useState(false);

    const act = async () => {
        setWorking(true);
        await onAction();
        setWorking(false);
    };

    const button = (
        <Button
            variant="outline"
            className="h-11"
            disabled={working}
            onClick={() => void act()}
        >
            {working && <Spinner />}
            {action}
        </Button>
    );

    return problem === null ? (
        <div className="flex items-center justify-between gap-3">
            <p className="min-w-0 text-sm wrap-anywhere">{done}</p>
            {button}
        </div>
    ) : (
        <>
            <Notice title={failed}>
                <p>{problem}</p>
                <p>{hint}</p>
            </Notice>
            {button}
        </>
    );
}

function Notice({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="rounded-lg bg-warning px-4 py-3 text-sm wrap-anywhere text-warning-foreground">
            <p className="font-semibold">{title}</p>
            {children}
        </div>
    );
}
