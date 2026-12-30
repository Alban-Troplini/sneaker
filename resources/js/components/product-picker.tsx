import { t } from '@/lib/i18n';
import { useHttp } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { CameraButton } from '@/components/camera-scanner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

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
    onSelect?: (product: Product) => void;
    /** Se c'è, un codice letto dal lettore non passa dall'elenco. */
    onScan?: (product: Product, variantId: number) => void;
    /** Gli articoli già nel modulo, segnati nell'elenco. */
    selectedIds?: number[];
    emptyText: string;
    /**
     * Il testo cercato, quando il campo sta fuori da qui: allora questo
     * componente mostra solo l'elenco.
     */
    search?: string;
    /** Cosa si apre sotto un articolo toccato, al posto di `onSelect`. */
    details?: (product: Product) => ReactNode;
    /** In fondo alla riga, per esempio il prezzo. */
    aside?: (product: Product) => ReactNode;
};

/**
 * Gli articoli disponibili, visibili da subito, con la ricerca per nome, marca
 * o codice. Il lettore di QR scrive nel campo e preme Invio.
 */
export function ProductPicker<Product extends Item>({
    url,
    onSelect,
    onScan,
    selectedIds = [],
    emptyText,
    search,
    details,
    aside,
}: Props<Product>) {
    const [text, setText] = useState('');
    /** Il testo a cui corrisponde l'elenco, che può essere diverso dal campo. */
    const [searched, setSearched] = useState('');
    const [products, setProducts] = useState<Product[] | null>(null);
    const [page, setPage] = useState(1);
    const [more, setMore] = useState(false);
    const [failed, setFailed] = useState(false);
    const [openId, setOpenId] = useState<number | null>(null);
    /** L'ultima ricerca partita: se le risposte si incrociano vale quella. */
    const latest = useRef(0);
    const started = useRef<string | null>(null);
    /** Le letture della fotocamera, una alla volta: così non se ne perde nessuna. */
    const readings = useRef(Promise.resolve());
    const http = useHttp<Record<string, never>, Page<Product>>({});

    const load = async (cerca: string, pagina: number) => {
        const request = ++latest.current;
        setFailed(false);

        try {
            const result = await http.get(url({ query: { cerca, pagina } }));

            if (request !== latest.current) {
                return;
            }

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

            if (pagina === 1) {
                // Un solo articolo trovato: si apre da solo.
                setOpenId(
                    cerca !== '' && result.products.length === 1 && scanned
                        ? scanned.id
                        : null,
                );
            }
        } catch {
            if (request === latest.current) {
                setFailed(true);
            }
        }
    };

    useEffect(() => {
        const wanted = search ?? '';

        if (started.current !== wanted) {
            started.current = wanted;
            void load(wanted, 1);
        }
    });

    return (
        <div role="search" className="flex flex-col gap-2">
            {search === undefined && (
                <>
                    <Label htmlFor="product-search">
                        {t('Aggiungi un articolo')}
                    </Label>
                    <div className="flex max-w-xl gap-2">
                        <Input
                            id="product-search"
                            type="search"
                            placeholder={t('Nome, marca o codice')}
                            autoComplete="off"
                            value={text}
                            onChange={(event) => {
                                setText(event.target.value);

                                // Campo svuotato: torna l'elenco completo.
                                if (
                                    event.target.value === '' &&
                                    searched !== ''
                                ) {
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
                            aria-label={t('Cerca articolo')}
                            disabled={http.processing}
                            onClick={() => void load(text.trim(), 1)}
                        >
                            <Search />
                        </Button>
                        <CameraButton
                            continuous={onScan !== undefined}
                            onCode={(code) => {
                                readings.current = readings.current.then(() =>
                                    load(code, 1),
                                );
                            }}
                        />
                    </div>
                </>
            )}
            <div role="status" className="max-w-xl text-sm">
                {failed && (
                    <p className="text-destructive">
                        {t('Elenco non caricato.')}{' '}
                        {search === undefined
                            ? t('Riprova con il pulsante Cerca.')
                            : t('Controlla la connessione e cerca di nuovo.')}
                    </p>
                )}
                {!failed && products === null && <Spinner />}
                {!failed && products?.length === 0 && (
                    <p className="text-muted-foreground">
                        {searched === ''
                            ? emptyText
                            : t('Nessun articolo trovato per ":searched".', {
                                  searched,
                              })}
                    </p>
                )}
            </div>
            {products !== null && products.length > 0 && (
                <ul
                    aria-label={t('Articoli disponibili')}
                    className={cn(
                        'max-w-xl divide-y rounded-xl border bg-card',
                        !details && 'max-h-80 overflow-y-auto',
                    )}
                >
                    {products.map((product) => (
                        <li key={product.id}>
                            <button
                                type="button"
                                className="flex min-h-11 w-full items-center gap-3 px-4 py-2 text-left outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
                                aria-expanded={
                                    details ? openId === product.id : undefined
                                }
                                onClick={() => {
                                    onSelect?.(product);
                                    setOpenId(
                                        openId === product.id
                                            ? null
                                            : product.id,
                                    );
                                }}
                            >
                                <Icon
                                    open={openId === product.id}
                                    expandable={details !== undefined}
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
                                        {t('Aggiunto')}
                                    </span>
                                )}
                                {aside && (
                                    <span className="shrink-0 text-sm tabular-nums">
                                        {aside(product)}
                                    </span>
                                )}
                            </button>
                            {openId === product.id && details?.(product)}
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
                        {t('Mostra altri')}
                    </Button>
                </div>
            )}
        </div>
    );
}

function Icon({ open, expandable }: { open: boolean; expandable: boolean }) {
    const Shape = !expandable ? Plus : open ? ChevronDown : ChevronRight;

    return (
        <Shape
            className="size-4 shrink-0 text-muted-foreground"
            aria-hidden="true"
        />
    );
}
