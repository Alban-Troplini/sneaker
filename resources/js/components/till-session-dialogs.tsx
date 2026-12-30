import { t } from '@/lib/i18n';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { MoneyField } from '@/components/money-field';
import { AmountRow, BigAmount, TillDialog } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Warning } from '@/components/warning';
import type { TillAnswer } from '@/hooks/use-till';
import { formatCents, formatDayAndTime, inputToCents } from '@/lib/format';
import type { ClosingResult, TillSession } from '@/types';

type OpenProps = {
    register: string;
    onOpen: (openingCents: number) => Promise<TillAnswer>;
    onClose: () => void;
    onClosed: () => void;
};

export function OpenRegisterDialog({
    register,
    onOpen,
    onClose,
    onClosed,
}: OpenProps) {
    const [amount, setAmount] = useState('');
    const { error, sending, send } = useSending();
    const cents = inputToCents(amount);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (cents !== null) {
            void send(() => onOpen(cents)).then((ok) => ok && onClose());
        }
    };

    return (
        <TillDialog
            title={t('Apri :register', { register })}
            description={t('Conta i contanti che lasci nel cassetto.')}
            onClose={onClose}
            onClosed={onClosed}
        >
            <form onSubmit={submit} className="grid gap-4">
                <MoneyField
                    label={t('Fondo iniziale')}
                    hint={t('Se il cassetto è vuoto, scrivi 0.')}
                    autoFocus
                    value={amount}
                    onChange={setAmount}
                />
                {error && <Warning title={error} />}
                <Button
                    type="submit"
                    className="h-12 text-base"
                    disabled={sending || cents === null}
                >
                    {sending && <Spinner />}
                    {t('Apri cassa')}
                </Button>
            </form>
        </TillDialog>
    );
}

type CloseProps = {
    register: string;
    /** Vuota se nel frattempo l'ha chiusa qualcun altro. */
    session: TillSession | null;
    onCloseSession: (
        session: TillSession,
        countedCents: number,
    ) => Promise<TillAnswer>;
    onClose: () => void;
    onClosed: () => void;
};

export function CloseRegisterDialog({
    register,
    session,
    onCloseSession,
    onClose,
    onClosed,
}: CloseProps) {
    const [amount, setAmount] = useState('');
    const [result, setResult] = useState<ClosingResult | null>(null);
    const { error, sending, send } = useSending();
    const cents = inputToCents(amount);

    if (result) {
        return (
            <TillDialog
                title={t(':register chiusa', { register })}
                description={t(':when, da :user', {
                    when: formatDayAndTime(result.closed_at),
                    user: result.user,
                })}
                onClose={onClose}
                onClosed={onClosed}
            >
                <Expected {...result} />
                <AmountRow
                    strong
                    label={t('Contati')}
                    amount={formatCents(result.counted_cents)}
                />
                <Difference
                    cents={result.counted_cents - result.expected_cents}
                />
                <Button className="h-12 text-base" autoFocus onClick={onClose}>
                    {t('Ho finito')}
                </Button>
            </TillDialog>
        );
    }

    if (session === null) {
        return (
            <TillDialog
                title={t(':register è già chiusa', { register })}
                description={t('L’ha chiusa qualcuno da un altro dispositivo.')}
                onClose={onClose}
                onClosed={onClosed}
            >
                {error && <Warning title={error} />}
                <Button className="h-12 text-base" onClick={onClose}>
                    {t('Ho capito')}
                </Button>
            </TillDialog>
        );
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (cents !== null) {
            void send(async () => {
                const answer = await onCloseSession(session, cents);

                if (answer.ok && answer.data.closing) {
                    setResult(answer.data.closing);
                }

                return answer;
            });
        }
    };

    return (
        <TillDialog
            title={t('Chiudi :register', { register })}
            description={t('Aperta: :when, da :user', {
                when: formatDayAndTime(session.opened_at),
                user: session.user,
            })}
            onClose={onClose}
            onClosed={onClosed}
        >
            <form onSubmit={submit} className="grid gap-4">
                <Expected {...session} />
                <MoneyField
                    label={t('Contanti contati nel cassetto')}
                    hint={t('Conta tutto, fondo compreso.')}
                    autoFocus
                    value={amount}
                    onChange={setAmount}
                />
                {cents !== null && (
                    <Difference cents={cents - session.expected_cents} />
                )}
                <p className="rounded-lg bg-warning px-4 py-3 text-sm text-warning-foreground">
                    {t('Dopo la chiusura l’importo non si può più cambiare.')}
                </p>
                {error && <Warning title={error} />}
                <div className="grid grid-cols-2 gap-2">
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
                        disabled={sending || cents === null}
                    >
                        {sending && <Spinner />}
                        {t('Chiudi cassa')}
                    </Button>
                </div>
            </form>
        </TillDialog>
    );
}

function Expected({
    opening_cents: opening,
    expected_cents: expected,
    refunds_cents: refunds,
}: {
    opening_cents: number;
    expected_cents: number;
    refunds_cents: number;
}) {
    return (
        <div className="grid gap-2">
            <AmountRow
                label={t('Fondo iniziale')}
                amount={formatCents(opening)}
            />
            <AmountRow
                label={t('Contanti incassati')}
                amount={formatCents(expected - opening + refunds)}
            />
            {refunds > 0 && (
                <AmountRow
                    label={t('Rimborsi in contanti')}
                    amount={formatCents(-refunds)}
                />
            )}
            <div className="border-t pt-2">
                <AmountRow
                    strong
                    label={t('Attesi')}
                    amount={formatCents(expected)}
                />
            </div>
        </div>
    );
}

function Difference({ cents }: { cents: number }) {
    if (cents === 0) {
        return (
            <BigAmount
                label={t('Differenza')}
                amount={formatCents(0)}
                tone="success"
            />
        );
    }

    return (
        <BigAmount
            label={cents < 0 ? t('Mancano') : t('In più')}
            amount={formatCents(Math.abs(cents))}
            tone="warning"
        />
    );
}

/** Un invio alla volta, con il motivo se non riesce. */
function useSending() {
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);

    const send = async (work: () => Promise<TillAnswer>) => {
        setSending(true);
        setError(null);
        const answer = await work();
        setSending(false);

        if (!answer.ok) {
            setError(answer.message);
        }

        return answer.ok;
    };

    return { error, sending, send };
}
