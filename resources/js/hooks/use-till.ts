import { http, router } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { show } from '@/routes/till';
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
import type { AddedVariant, TillState } from '@/types';

type Request = { url: string; method: string };

type Answer = {
    state?: TillState;
    added?: AddedVariant;
    /** Il testo non è un codice: va cercato tra i nomi. */
    search?: string;
};

/** La risposta del server a una richiesta non riuscita; senza rete non c'è. */
function refusal(error: unknown): { status: number; data: string } | null {
    return error instanceof Error && 'response' in error
        ? (error.response as { status: number; data: string })
        : null;
}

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

            return true;
        } catch (error) {
            const response = refusal(error);
            const status = response?.status ?? 0;

            // Accesso scaduto o cassa disattivata: si riparte dalla pagina.
            if ([401, 403, 409, 419].includes(status)) {
                if (status === 409) {
                    router.visit(show());
                } else {
                    window.location.assign(show.url());
                }

                return false;
            }

            setAdded(null);
            fail(
                response && status === 422
                    ? (JSON.parse(response.data) as { message: string }).message
                    : status === 404
                      ? `${what}: non c'è più.`
                      : `${what}: operazione non riuscita. Controlla la connessione e il carrello, poi riprova.`,
            );

            // La risposta può essersi persa dopo il salvataggio: si mostra il carrello vero.
            await send(showCart(registerId)).catch(() => undefined);

            return false;
        }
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
            run(scan(registerId), `Codice ${code}`, { code }),
        add: (variantId: number) =>
            run(
                add({ register: registerId, variant: variantId }),
                'Articolo non aggiunto',
            ),
        change: (variantId: number, change: 1 | -1) =>
            run(
                update({ register: registerId, variant: variantId }),
                'Quantità non cambiata',
                { change },
            ),
        setQty: (variantId: number, qty: string) =>
            run(
                update({ register: registerId, variant: variantId }),
                'Quantità non cambiata',
                { qty },
            ),
        remove: (variantId: number) => {
            setAdded(null);

            return run(
                remove({ register: registerId, variant: variantId }),
                'Riga non eliminata',
            );
        },
        clear: () => {
            setAdded(null);

            return run(clear(registerId), 'Carrello non svuotato');
        },
        suspend: () => {
            setAdded(null);

            return run(suspend(registerId), 'Carrello non sospeso');
        },
        resume: (cartId: number) => {
            setAdded(null);

            return run(
                resume({ register: registerId, cart: cartId }),
                'Carrello non ripreso',
            );
        },
    };
}
