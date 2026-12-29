/** Il codice intero scritto dal lettore, anche in coda a un testo già nel campo. */
const scanned = /[vs]\d{8}$/i;

/** Un codice scritto a mano in breve, per esempio "v1234". */
const typed = /^[vs]\d{1,8}$/i;

/** Il codice contenuto in un testo; senza lettera un numero può essere un nome. */
export function scanCode(text: string): string | null {
    return (scanned.exec(text) ?? typed.exec(text))?.[0] ?? null;
}
