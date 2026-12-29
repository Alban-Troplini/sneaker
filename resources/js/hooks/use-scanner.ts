import { useEffect, useEffectEvent } from 'react';
import type { RefObject } from 'react';
import { scanCode } from '@/lib/scan';

/** Il lettore scrive molto più in fretta di una persona. */
const MAX_GAP_MS = 100;

/**
 * Raccoglie le letture che arrivano quando il campo del lettore non è attivo.
 * Di solito basta spostare lì ciò che si scrive; dentro una finestra o nel
 * campo della quantità si riconosce il codice dalla lettera iniziale e il suo
 * Invio non preme nessun pulsante.
 */
export function useScanner(
    field: RefObject<HTMLInputElement | null>,
    onCode: (code: string) => void,
) {
    const read = useEffectEvent(onCode);

    useEffect(() => {
        let buffer = '';
        let last = 0;

        const listen = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;

            if (
                target === field.current ||
                event.ctrlKey ||
                event.metaKey ||
                event.altKey ||
                event.key === 'Shift'
            ) {
                return;
            }

            const blocked =
                target?.closest(
                    'input, textarea, [role="dialog"], [role="menu"]',
                ) || document.querySelector('[role="dialog"], [role="menu"]');

            if (!blocked) {
                // Il carattere finisce nel campo, perché il tasto è ancora premuto.
                if (event.key.length === 1 && event.key !== ' ') {
                    field.current?.focus();
                }

                return;
            }

            const now = Date.now();
            const follows = buffer !== '' && now - last < MAX_GAP_MS;
            last = now;

            if (/^[vs]$/i.test(event.key)) {
                buffer = event.key;
            } else if (follows && /^\d$/.test(event.key)) {
                buffer += event.key;
            } else {
                const code =
                    follows && event.key === 'Enter' ? scanCode(buffer) : null;
                buffer = '';

                if (code === null) {
                    return;
                }

                read(code);
            }

            event.preventDefault();
            event.stopPropagation();
        };

        document.addEventListener('keydown', listen, true);

        return () => document.removeEventListener('keydown', listen, true);
    }, [field]);
}
