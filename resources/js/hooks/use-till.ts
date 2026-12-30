import { t } from '@/lib/i18n';
import { http, router } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { close, customer, open, reprint, sell, show } from '@/routes/till';
import {
    add,
    clear,
    remove,
    resume,
    scan,
    show as showCart,
    suspend,
    update,
} from '@/routes/till/cart';
import { email, print } from '@/routes/till/invoice';
import type {
    AddedVariant,
    ClosingResult,
    CustomerData,
    CustomerForm,
    InvoiceDelivery,
    SalePayment,
    SaleResult,
    TillSession,
    TillState,
} from '@/types';

type Request = { url: string; method: string };

type Answer = {
    state?: TillState;
    added?: AddedVariant;
    /** Il testo non è un codice: va cercato tra i nomi. */
    search?: string;
    /** È il codice di una vendita: si apre il suo reso. */
    return_url?: string;
    sale?: SaleResult['sale'];
    receipt?: SaleResult['receipt'];
    invoice?: SaleResult['invoice'];
    /** I dati del cliente controllati e messi in ordine. */
    customer?: CustomerData;
    customer_name?: string;
    closing?: ClosingResult;
};

/** Com'è andato un incasso, un'apertura, una chiusura o una ristampa. */
export type TillAnswer =
    | { ok: true; data: Answer }
    | {
          ok: false;
          message: string;
          /** Gli importi mostrati non valgono più: vanno riletti e confermati. */
          changed: boolean;
          /** Cosa correggere, campo per campo. */
          errors: Record<string, string>;
          /** La cassa di adesso, se si è riusciti a rileggerla. */
          state?: TillState;
      };

/** La risposta del server a una richiesta non riuscita; senza rete non c'è. */
function refusal(error: unknown): { status: number; data: string } | null {
    return error instanceof Error && 'response' in error
        ? (error.response as { status: number; data: string })
        : null;
}

/** Accesso scaduto, permesso tolto o cassa disattivata. */
const gone = [401, 403, 409, 419];

export type TillError = { id: number; message: string };

/**
 * Il carrello di una cassa. Le operazioni partono una alla volta, nell'ordine
 * in cui arrivano: le letture veloci non si perdono e non si scavalcano.
 */
export function useTill(
    registerId: number,
    initial: TillState,
    onSearch: (text: string) => void,
) {
    const [state, setState] = useState(initial);
    const [added, setAdded] = useState<AddedVariant | null>(null);
    const [errors, setErrors] = useState<TillError[]>([]);
    const [waiting, setWaiting] = useState(0);
    const queue = useRef(Promise.resolve());
    const errorId = useRef(0);

    const send = async (
        { url, method }: Request,
        data?: Record<string, unknown>,
    ) => {
        const response = await http.getClient().request({
            url,
            method: method as 'get',
            data,
            headers: { Accept: 'application/json' },
        });
        const answer = JSON.parse(response.data) as Answer;

        if (answer.state) {
            setState(answer.state);
        }

        return answer;
    };

    const fail = (message: string) =>
        setErrors((current) => [
            ...current,
            { id: ++errorId.current, message },
        ]);

    /** Accesso scaduto o cassa disattivata: si riparte dalla pagina. */
    const leave = (status: number) => {
        if (status === 409) {
            router.visit(show());
        } else {
            window.location.assign(show.url());
        }
    };

    /** Restituisce vero se l'operazione è riuscita. */
    const attempt = async (
        request: Request,
        data: Record<string, unknown> | undefined,
        what: string,
    ) => {
        try {
            const answer = await send(request, data);

            if (answer.added) {
                setAdded(answer.added);
            }

            if (answer.search !== undefined) {
                onSearch(answer.search);
            }

            if (answer.return_url !== undefined) {
                router.visit(answer.return_url);
            }

            return true;
        } catch (error) {
            const response = refusal(error);
            const status = response?.status ?? 0;

            if (gone.includes(status)) {
                leave(status);

                return false;
            }

            setAdded(null);
            fail(
                response && status === 422
                    ? (JSON.parse(response.data) as { message: string }).message
                    : status === 404
                      ? t(":what: non c'è più.", { what })
                      : t(
                            ':what: operazione non riuscita. Controlla la connessione e il carrello, poi riprova.',
                            { what },
                        ),
            );

            // La risposta può essersi persa dopo il salvataggio: si mostra il carrello vero.
            await send(showCart(registerId)).catch(() => undefined);

            return false;
        }
    };

    /**
     * Come `run`, ma l'esito va a chi l'ha chiesto, che lo mostra nella sua
     * finestra.
     */
    const ask = (
        request: Request,
        data: Record<string, unknown>,
        lost: string,
    ): Promise<TillAnswer> => {
        setWaiting((count) => count + 1);

        const result = queue.current.then(async (): Promise<TillAnswer> => {
            try {
                return { ok: true, data: await send(request, data) };
            } catch (error) {
                const response = refusal(error);
                const status = response?.status ?? 0;

                if (gone.includes(status)) {
                    leave(status);
                }

                const refused =
                    response && status === 422
                        ? (JSON.parse(response.data) as {
                              message: string;
                              changed?: boolean;
                              errors?: Record<string, string[]>;
                          })
                        : null;
                const now = await send(showCart(registerId)).catch(() => null);

                return {
                    ok: false,
                    message: refused?.message ?? lost,
                    changed: refused?.changed ?? false,
                    errors: Object.fromEntries(
                        Object.entries(refused?.errors ?? {}).map(
                            ([field, messages]) => [field, messages[0] ?? ''],
                        ),
                    ),
                    state: now?.state,
                };
            }
        });
        queue.current = result.then(() => setWaiting((count) => count - 1));

        return result;
    };

    const run = (
        request: Request,
        what: string,
        data?: Record<string, unknown>,
    ): Promise<boolean> => {
        setWaiting((count) => count + 1);

        const result = queue.current.then(() => attempt(request, data, what));
        queue.current = result.then(() => setWaiting((count) => count - 1));

        return result;
    };

    const refresh = () => {
        queue.current = queue.current.then(() =>
            send(showCart(registerId)).then(
                () => undefined,
                () => undefined,
            ),
        );
    };
    const onReturn = useEffectEvent(refresh);

    // Un altro dispositivo può aver cambiato il carrello mentre la pagina era nascosta.
    useEffect(() => {
        const listen = () => {
            if (document.visibilityState === 'visible') {
                onReturn();
            }
        };

        listen();
        window.addEventListener('focus', listen);
        document.addEventListener('visibilitychange', listen);

        return () => {
            window.removeEventListener('focus', listen);
            document.removeEventListener('visibilitychange', listen);
        };
    }, []);

    return {
        ...state,
        added,
        errors,
        busy: waiting > 0,
        dismissAdded: () => setAdded(null),
        dismissErrors: () => setErrors([]),
        refresh,
        scan: (code: string) =>
            run(scan(registerId), t('Codice :code', { code }), { code }),
        add: (variantId: number) =>
            run(
                add({ register: registerId, variant: variantId }),
                t('Articolo non aggiunto'),
            ),
        change: (variantId: number, change: 1 | -1) =>
            run(
                update({ register: registerId, variant: variantId }),
                t('Quantità non cambiata'),
                { change },
            ),
        setQty: (variantId: number, qty: string) =>
            run(
                update({ register: registerId, variant: variantId }),
                t('Quantità non cambiata'),
                { qty },
            ),
        remove: (variantId: number) => {
            setAdded(null);

            return run(
                remove({ register: registerId, variant: variantId }),
                t('Riga non eliminata'),
            );
        },
        clear: () => {
            setAdded(null);

            return run(clear(registerId), t('Carrello non svuotato'));
        },
        suspend: () => {
            setAdded(null);

            return run(suspend(registerId), t('Carrello non sospeso'));
        },
        resume: (cartId: number) => {
            setAdded(null);

            return run(
                resume({ register: registerId, cart: cartId }),
                t('Carrello non ripreso'),
            );
        },
        open: (openingCents: number) =>
            ask(
                open(registerId),
                { opening_cents: openingCents },
                t(
                    'Non si sa se la cassa è stata aperta: controlla la connessione e riprova.',
                ),
            ),
        close: (session: TillSession, countedCents: number) =>
            ask(
                close(session.id),
                {
                    counted_cents: countedCents,
                    expected_cents: session.expected_cents,
                },
                t(
                    'Non si sa se la cassa è stata chiusa: controlla la connessione e riprova.',
                ),
            ),
        sell: (
            payment: SalePayment &
                Partial<InvoiceDelivery> & { customer?: CustomerData },
        ) => {
            setAdded(null);

            return ask(
                sell(registerId),
                payment,
                t(
                    'La connessione è caduta e non si sa se la vendita è registrata. Premi di nuovo Incassa: se c’è già, non viene registrata due volte.',
                ),
            );
        },
        reprint: (saleId: number) =>
            ask(
                reprint({ register: registerId, sale: saleId }),
                {},
                t('Ristampa non riuscita: controlla la connessione e riprova.'),
            ),
        checkCustomer: (form: CustomerForm) =>
            ask(
                customer(),
                form,
                t('Dati non controllati: controlla la connessione e riprova.'),
            ),
        reprintInvoice: (saleId: number) =>
            ask(
                print({ register: registerId, sale: saleId }),
                {},
                t('Ristampa non riuscita: controlla la connessione e riprova.'),
            ),
        sendInvoice: (saleId: number, recipient: string) =>
            ask(
                email({ register: registerId, sale: saleId }),
                { email: recipient },
                t('Invio non riuscito: controlla la connessione e riprova.'),
            ),
    };
}
