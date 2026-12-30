import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import { CameraButton } from '@/components/camera-scanner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/articles';

type Props = {
    search?: string;
    placeholder?: string;
    /** Cosa si scrive nel campo, per chi usa un lettore di schermo. */
    label?: string;
    /**
     * Cosa fare del testo, se non serve aprire la ricerca degli articoli.
     * Restituisce vero se il campo va svuotato per la lettura successiva.
     */
    onSearch?: (text: string) => boolean;
    inputRef?: RefObject<HTMLInputElement | null>;
    /**
     * Su tablet e telefono il campo è attivo senza tastiera sullo schermo: si
     * apre solo toccandolo.
     */
    quietKeyboard?: boolean;
    /** La fotocamera resta aperta e legge un articolo dopo l'altro. */
    continuousCamera?: boolean;
};

/**
 * Il lettore di QR si comporta come una tastiera: scrive il codice e preme
 * Invio. Per questo il campo è già attivo e il testo cercato è selezionato: la
 * lettura successiva lo sostituisce.
 */
export function ScanField({
    search: searched = '',
    placeholder = t('Scansiona il QR o scrivi codice, nome o marca'),
    label = t('Codice, nome o marca'),
    onSearch,
    inputRef,
    quietKeyboard = false,
    continuousCamera = false,
}: Props) {
    const [text, setText] = useState(searched);
    const [touched, setTouched] = useState(false);

    const search = (wanted: string) => {
        if (wanted === '') {
            return;
        }

        if (!onSearch) {
            router.get(index.url(), { cerca: wanted });
        } else if (onSearch(wanted)) {
            setText('');
        } else {
            inputRef?.current?.select();
        }
    };

    return (
        <form
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                search(text.trim());
            }}
            role="search"
            className="flex max-w-xl gap-2"
        >
            <Input
                ref={inputRef}
                aria-label={label}
                placeholder={placeholder}
                autoComplete="off"
                autoFocus
                spellCheck={false}
                inputMode={quietKeyboard && !touched ? 'none' : undefined}
                value={text}
                onPointerDown={() => setTouched(true)}
                onBlur={() => setTouched(false)}
                onFocus={(event) => event.target.select()}
                onChange={(event) => {
                    setText(event.target.value);

                    // Campo svuotato a mano: chi cerca torna all'elenco di partenza.
                    if (event.target.value === '') {
                        onSearch?.('');
                    }
                }}
            />
            <Button
                type="submit"
                variant="outline"
                size="icon"
                className="shrink-0"
                aria-label={t('Cerca')}
            >
                <Search />
            </Button>
            <CameraButton
                continuous={continuousCamera}
                onCode={search}
                onClosed={() => inputRef?.current?.focus()}
            />
        </form>
    );
}
