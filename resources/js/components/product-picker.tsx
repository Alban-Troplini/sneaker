import { useHttp } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type Item = { id: number; name: string; brand: string };

type Page<Product> = {
    products: Product[];
    more: boolean;
    /** La taglia letta dal lettore di QR, se l'elenco la riconosce. */
    variant_id?: number | null;
};

type Props<Product> = {
    /** L'indirizzo dell'elenco, con `cerca` e `pagina`. */
    url: (options: { query: { cerca: string; pagina: number } }) => string;
    onSelect: (product: Product) => void;
    /** Se c'è, un codice letto dal lettore non passa dall'elenco. */
    onScan?: (product: Product, variantId: number) => void;
    /** Gli articoli già nel modulo, segnati nell'elenco. */
    selectedIds: number[];
    emptyText: string;
};

/**
 * Gli articoli disponibili, visibili da subito, con la ricerca per nome, marca
 * o codice. Il lettore di QR scrive nel campo e preme Invio.
 */
export function ProductPicker<Product extends Item>({
    url,
    onSelect,
    onScan,
    selectedIds,
    emptyText,
}: Props<Product>) {
    const [text, setText] = useState('');
    /** Il testo a cui corrisponde l'elenco, che può essere diverso dal campo. */
    const [searched, setSearched] = useState('');
    const [products, setProducts] = useState<Product[] | null>(null);
    const [page, setPage] = useState(1);
    const [more, setMore] = useState(false);
    const [failed, setFailed] = useState(false);
    const started = useRef(false);
    const http = useHttp<Record<string, never>, Page<Product>>({});

    const load = async (cerca: string, pagina: number) => {
        setFailed(false);

        try {
            const result = await http.get(url({ query: { cerca, pagina } }));
            const scanned = result.products[0];

            if (onScan && scanned && result.variant_id) {
                onScan(scanned, result.variant_id);
                setText('');

                return;
            }

            setProducts((current) =>
                pagina === 1
                    ? result.products
                    : [...(current ?? []), ...result.products],
            );
            setSearched(cerca);
            setPage(pagina);
            setMore(result.more);
        } catch {
            setFailed(true);
        }
    };

    useEffect(() => {
        if (!started.current) {
            started.current = true;
            void load('', 1);
        }
    });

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
                    onChange={(event) => {
                        setText(event.target.value);

                        // Campo svuotato: torna l'elenco completo.
                        if (event.target.value === '' && searched !== '') {
                            void load('', 1);
                        }
                    }}
                    onKeyDown={(event) => {
                        // Sta dentro un modulo: Invio cerca, non salva.
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            void load(text.trim(), 1);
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
                    onClick={() => void load(text.trim(), 1)}
                >
                    <Search />
                </Button>
            </div>
            <div role="status" className="max-w-xl text-sm">
                {failed && (
                    <p className="text-destructive">
                        Elenco non caricato. Riprova con il pulsante Cerca.
                    </p>
                )}
                {!failed && products === null && <Spinner />}
                {!failed && products?.length === 0 && (
                    <p className="text-muted-foreground">
                        {searched === ''
                            ? emptyText
                            : `Nessun articolo trovato per "${searched}".`}
                    </p>
                )}
            </div>
            {products !== null && products.length > 0 && (
                <ul
                    aria-label="Articoli disponibili"
                    className="max-h-80 max-w-xl divide-y overflow-y-auto rounded-xl border bg-card"
                >
                    {products.map((product) => (
                        <li key={product.id}>
                            <button
                                type="button"
                                className="flex min-h-11 w-full items-center gap-3 px-4 py-2 text-left outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
                                onClick={() => onSelect(product)}
                            >
                                <Plus
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="block font-medium wrap-anywhere">
                                        {product.name}
                                    </span>
                                    <span className="block text-xs wrap-anywhere text-muted-foreground">
                                        {product.brand}
                                    </span>
                                </span>
                                {selectedIds.includes(product.id) && (
                                    <span className="shrink-0 text-xs text-muted-foreground">
                                        Aggiunto
                                    </span>
                                )}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {more && (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={http.processing}
                        onClick={() => void load(searched, page + 1)}
                    >
                        Mostra altri
                    </Button>
                </div>
            )}
        </div>
    );
}
