import { useHttp } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { products as searchProducts } from '@/routes/receipts';
import type { ReceiptProduct } from '@/types';

type Props = {
    onSelect: (product: ReceiptProduct) => void;
};

/** Cerca un articolo per nome, marca o codice e lo aggiunge al carico. */
export function ReceiptProductSearch({ onSelect }: Props) {
    const [text, setText] = useState('');
    const [results, setResults] = useState<ReceiptProduct[] | null>(null);
    const [failed, setFailed] = useState(false);
    const http = useHttp<Record<string, never>, { products: ReceiptProduct[] }>(
        {},
    );

    const search = async () => {
        if (text.trim() === '') {
            return;
        }

        setFailed(false);

        try {
            const url = searchProducts.url({ query: { cerca: text.trim() } });
            setResults((await http.get(url)).products);
        } catch {
            setResults(null);
            setFailed(true);
        }
    };

    const select = (product: ReceiptProduct) => {
        onSelect(product);
        setText('');
        setResults(null);
    };

    return (
        <div role="search" className="flex flex-col gap-2">
            <Label htmlFor="product-search">Aggiungi un articolo</Label>
            <div className="flex max-w-xl gap-2">
                <Input
                    id="product-search"
                    type="search"
                    placeholder="Nome, marca o codice"
                    autoComplete="off"
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                    onKeyDown={(event) => {
                        // Sta dentro il modulo del carico: Invio cerca, non salva.
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            void search();
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="shrink-0"
                    aria-label="Cerca articolo"
                    disabled={http.processing}
                    onClick={() => void search()}
                >
                    <Search />
                </Button>
            </div>
            <div role="status" className="max-w-xl text-sm">
                {failed && (
                    <p className="text-destructive">
                        Ricerca non riuscita. Riprova.
                    </p>
                )}
                {results?.length === 0 && (
                    <p className="text-muted-foreground">
                        Nessun articolo trovato. Il prodotto deve essere attivo
                        e avere colori e taglie.
                    </p>
                )}
            </div>
            {results !== null && results.length > 0 && (
                <ul className="max-w-xl divide-y rounded-xl border bg-card">
                    {results.map((product) => (
                        <li key={product.id}>
                            <button
                                type="button"
                                className="flex min-h-11 w-full items-center gap-3 px-4 py-2 text-left outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                onClick={() => select(product)}
                            >
                                <Plus
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span className="min-w-0">
                                    <span className="block font-medium wrap-anywhere">
                                        {product.name}
                                    </span>
                                    <span className="block text-xs wrap-anywhere text-muted-foreground">
                                        {product.brand}
                                    </span>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
