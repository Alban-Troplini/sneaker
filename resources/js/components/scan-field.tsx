import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/articles';

/**
 * Il lettore di QR si comporta come una tastiera: scrive il codice e preme
 * Invio. Per questo il campo è già attivo e si svuota dopo ogni lettura.
 */
export function ScanField() {
    const [code, setCode] = useState('');

    const search = (event: FormEvent) => {
        event.preventDefault();

        if (code.trim() === '') {
            return;
        }

        router.get(index.url(), { codice: code.trim() });
        setCode('');
    };

    return (
        <form onSubmit={search} role="search" className="flex max-w-xl gap-2">
            <Input
                aria-label="Codice articolo"
                placeholder="Scansiona il QR o scrivi il codice"
                autoComplete="off"
                autoCapitalize="characters"
                autoFocus
                spellCheck={false}
                value={code}
                onChange={(event) => setCode(event.target.value)}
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
