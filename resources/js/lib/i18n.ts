import { Fragment, createElement } from 'react';
import type { ReactNode } from 'react';

/**
 * I testi dell'app sono scritti in italiano nel codice, dentro `t`, `tn` o
 * `rich`: il testo italiano è la chiave di `lang/xx.json`, lo stesso file che usa
 * il server. Se una traduzione manca resta l'italiano.
 *
 * Il server mette le traduzioni nella pagina (`app.blade.php`), che si ricarica
 * tutta quando cambia la lingua. Per questo `t` si può usare anche fuori dai
 * componenti, per esempio nelle colonne di una tabella.
 */
export const language = document.documentElement.lang || 'it';

const dictionary = JSON.parse(
    document.getElementById('texts')?.textContent || '{}',
) as Record<string, string>;

type Values = Record<string, string | number>;

/** Il contesto di un testo con due significati, "Stampa [menu]": non si vede mai. */
const context = / \[[^\]]+\]$/;

function find(text: string): string {
    return dictionary[text] || text.replace(context, '');
}

function fill(text: string, values: Values): string {
    return text.replace(/:([a-z_]+)/g, (whole, name: string) =>
        name in values ? String(values[name]) : whole,
    );
}

/** Un testo nella lingua di chi guarda: `t('Pagina :page', { page: 2 })`. */
export function t(text: string, values: Values = {}): string {
    return fill(find(text), values);
}

/** Singolare o plurale: `tn(':count pezzo|:count pezzi', 3)`. */
export function tn(text: string, count: number, values: Values = {}): string {
    const [one = '', many = one] = find(text).split('|');

    return fill(count === 1 ? one : many, { count, ...values });
}

/** Come `t`, con dentro un link o un altro elemento: `rich('Vai a :link', …)`. */
export function rich(
    text: string,
    values: Record<string, ReactNode>,
): ReactNode[] {
    return find(text)
        .split(/(:[a-z_]+)/)
        .map((part, index) =>
            createElement(
                Fragment,
                { key: index },
                part.startsWith(':') && part.slice(1) in values
                    ? values[part.slice(1)]
                    : part,
            ),
        );
}
