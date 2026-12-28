import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/articles';

/**
 * Il lettore di QR si comporta come una tastiera: scrive il codice e preme
 * Invio. Per questo il campo è già attivo e il testo cercato è selezionato: la
 * lettura successiva lo sostituisce.
 */
export function ScanField({ search: searched = '' }: { search?: string }) {
    const [text, setText] = useState(searched);

    const search = (event: FormEvent) => {
        event.preventDefault();

        if (text.trim() !== '') {
            router.get(index.url(), { cerca: text.trim() });
        }
    };

    return (
        <form onSubmit={search} role="search" className="flex max-w-xl gap-2">
            <Input
                aria-label="Codice, nome o marca"
                placeholder="Scansiona il QR o scrivi codice, nome o marca"
                autoComplete="off"
                autoFocus
                spellCheck={false}
                value={text}
                onFocus={(event) => event.target.select()}
                onChange={(event) => setText(event.target.value)}
            />
            <Button
                type="submit"
                variant="outline"
                size="icon"
                className="shrink-0"
                aria-label="Cerca"
            >
                <Search />
            </Button>
        </form>
    );
}
