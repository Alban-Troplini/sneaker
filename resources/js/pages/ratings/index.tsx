import { Head, Link, router, useRemember } from '@inertiajs/react';
import { GitCompareArrows, Search, Star, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { ProductPhoto } from '@/components/product-photo';
import { Average, Defects, DefectsNote } from '@/components/rating-figures';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { comparisonProblem, MAX_COMPARED, MIN_COMPARED } from '@/lib/ratings';
import { edit as editCriteria } from '@/routes/categories/criteria';
import { edit } from '@/routes/products/ratings';
import { compare, index } from '@/routes/ratings';
import type {
    CategoryOption,
    PaginationData,
    RatedProduct,
    RatingChoice,
} from '@/types';

type Order = 'media' | 'difetti';

type Filters = {
    cerca: string;
    categoria: number | null;
    ordine: Order;
    non_votati: boolean;
};

type Props = {
    products: RatedProduct[];
    pagination: PaginationData;
    unrated_count: number;
    filters: Filters;
    categories: CategoryOption[];
    /** I prodotti già scelti, tornando dal confronto. */
    chosen: RatingChoice[];
    reliable_from: number;
};

const ALL = 'tutte';

export default function RatingsIndex({
    products,
    pagination,
    unrated_count: unratedCount,
    filters,
    categories,
    chosen: initial,
    reliable_from: reliableFrom,
}: Props) {
    const [search, setSearch] = useState(filters.cerca);
    // Restano scelti cambiando pagina o filtro, e tornando indietro dal confronto.
    const [chosen, setChosen] = useRemember(initial, 'rating-scelti');

    const apply = (changes: Partial<Filters>) => {
        const next = { ...filters, cerca: search.trim(), ...changes };

        router.get(
            index.url(),
            {
                ...(next.cerca && { cerca: next.cerca }),
                ...(next.categoria && { categoria: next.categoria }),
                ...(next.ordine !== 'media' && { ordine: next.ordine }),
                ...(next.non_votati && { non_votati: 1 }),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        apply({});
    };

    const isChosen = ({ id }: RatingChoice) =>
        chosen.some((product) => product.id === id);

    const toggle = ({ id, name, criteria_from }: RatingChoice) =>
        setChosen(
            isChosen({ id, name, criteria_from })
                ? chosen.filter((product) => product.id !== id)
                : [...chosen, { id, name, criteria_from }],
        );

    const columns: Column<RatedProduct>[] = [
        {
            key: 'name',
            header: 'Prodotto',
            cell: (product) => (
                <div className="flex items-center gap-3">
                    <CompareBox
                        name={product.name}
                        checked={isChosen(product)}
                        full={chosen.length >= MAX_COMPARED}
                        onToggle={() => toggle(product)}
                    />
                    <ProductPhoto
                        url={product.photo_url}
                        className="md:max-lg:hidden"
                    />
                    <div className="min-w-0">
                        <RowLink
                            href={edit(product.id)}
                            label={product.name}
                            detail={`${product.brand} · ${product.category}`}
                            action="Voti di"
                        />
                        {!product.active && (
                            <Badge variant="secondary">Disattivato</Badge>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'score',
            header: 'Media',
            numeric: true,
            cell: (product) =>
                product.criteria_from === null ? (
                    <Link
                        href={editCriteria(product.category_id)}
                        className="inline-flex min-h-11 items-center text-primary underline underline-offset-4"
                        aria-label={`Aggiungi i criteri alla categoria ${product.category}`}
                    >
                        Mancano i criteri
                    </Link>
                ) : (
                    <Average score={product.score} />
                ),
        },
        {
            key: 'defects',
            header: 'Resi per difetto',
            numeric: true,
            cell: (product) => <Defects defects={product.defects} />,
        },
    ];

    return (
        <>
            <Head title="Rating" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Rating"
                    description="Voti tecnici e resi per difetto. Tocca un prodotto per votarlo; spunta quelli da confrontare."
                />

                <div className="grid gap-2 lg:grid-cols-[1fr_auto_auto_auto]">
                    <form
                        onSubmit={submitSearch}
                        role="search"
                        className="flex gap-2"
                    >
                        <Input
                            type="search"
                            aria-label="Cerca per nome o marca"
                            placeholder="Cerca per nome o marca"
                            className="h-11"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            className="size-11 shrink-0"
                            aria-label="Cerca"
                        >
                            <Search />
                        </Button>
                    </form>
                    <Select
                        value={
                            filters.categoria ? String(filters.categoria) : ALL
                        }
                        onValueChange={(value) =>
                            apply({
                                categoria: value === ALL ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger
                            aria-label="Categoria"
                            className="w-full data-[size=default]:h-11 lg:w-52"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>
                                Tutte le categorie
                            </SelectItem>
                            {categories.map((option) => (
                                <SelectItem
                                    key={option.id}
                                    value={String(option.id)}
                                >
                                    {option.path}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={filters.ordine}
                        onValueChange={(value) =>
                            apply({ ordine: value as Order })
                        }
                    >
                        <SelectTrigger
                            aria-label="Ordine"
                            className="w-full data-[size=default]:h-11 lg:w-48"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="media">
                                Media più alta
                            </SelectItem>
                            <SelectItem value="difetti">Più difetti</SelectItem>
                        </SelectContent>
                    </Select>
                    <Button
                        type="button"
                        size="lg"
                        variant={filters.non_votati ? 'default' : 'outline'}
                        aria-pressed={filters.non_votati}
                        onClick={() =>
                            apply({ non_votati: !filters.non_votati })
                        }
                    >
                        Non votati ({unratedCount})
                    </Button>
                </div>

                {products.length > 0 ? (
                    <>
                        <DataTable
                            columns={columns}
                            rows={products}
                            rowKey={(product) => product.id}
                            caption="Rating dei prodotti"
                        />
                        <Pagination pagination={pagination} keepState />
                        <DefectsNote reliableFrom={reliableFrom} />
                    </>
                ) : (
                    <EmptyState
                        icon={Star}
                        title="Nessun prodotto"
                        description={
                            filters.non_votati
                                ? 'Con questi filtri non c’è nessun prodotto da votare.'
                                : 'Prova con un altro nome o con tutte le categorie.'
                        }
                    />
                )}
            </div>
            {chosen.length > 0 && (
                <ChosenBar
                    chosen={chosen}
                    onRemove={toggle}
                    onClear={() => setChosen([])}
                />
            )}
        </>
    );
}

/** La casella per scegliere un prodotto; con quattro già scelti si possono solo togliere. */
function CompareBox({
    name,
    checked,
    full,
    onToggle,
}: {
    name: string;
    checked: boolean;
    full: boolean;
    onToggle: () => void;
}) {
    return (
        <label className="-ml-2 flex size-11 shrink-0 cursor-pointer items-center justify-center has-disabled:cursor-not-allowed">
            <Checkbox
                className="size-6"
                aria-label={`Confronta ${name}`}
                checked={checked}
                disabled={full && !checked}
                onCheckedChange={onToggle}
            />
        </label>
    );
}

/** I prodotti scelti, sempre in vista in fondo alla pagina. */
function ChosenBar({
    chosen,
    onRemove,
    onClear,
}: {
    chosen: RatingChoice[];
    onRemove: (product: RatingChoice) => void;
    onClear: () => void;
}) {
    const problem = comparisonProblem(chosen);
    const ready = problem === null && chosen.length >= MIN_COMPARED;

    return (
        <section
            aria-label="Prodotti da confrontare"
            className="sticky bottom-0 z-10 mt-auto flex flex-col gap-3 border-t bg-background p-4 md:rounded-b-xl md:px-6"
        >
            <div className="flex flex-wrap gap-2">
                {chosen.map((product) => (
                    <Button
                        key={product.id}
                        type="button"
                        variant="secondary"
                        className="h-11 max-w-full"
                        aria-label={`Togli ${product.name} dal confronto`}
                        onClick={() => onRemove(product)}
                    >
                        <span className="truncate">{product.name}</span>
                        <X />
                    </Button>
                ))}
            </div>
            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <p
                    role="status"
                    className={
                        problem
                            ? 'text-sm wrap-anywhere text-destructive-foreground'
                            : 'text-sm text-muted-foreground'
                    }
                >
                    {problem ??
                        (chosen.length < MIN_COMPARED
                            ? 'Scegli almeno un altro prodotto.'
                            : chosen.length === MAX_COMPARED
                              ? `Sono ${MAX_COMPARED}, il massimo. Per cambiarne uno, toglilo qui sopra.`
                              : `${chosen.length} prodotti, al massimo ${MAX_COMPARED}.`)}
                </p>
                <div className="flex gap-2">
                    <Button
                        type="button"
                        size="lg"
                        variant="outline"
                        onClick={onClear}
                    >
                        Svuota
                    </Button>
                    {ready ? (
                        <Button
                            size="lg"
                            className="flex-1 md:flex-none"
                            asChild
                        >
                            <Link
                                href={compare({
                                    query: {
                                        prodotti: chosen
                                            .map(({ id }) => id)
                                            .join(','),
                                    },
                                })}
                            >
                                <GitCompareArrows />
                                Confronta
                            </Link>
                        </Button>
                    ) : (
                        <Button
                            size="lg"
                            className="flex-1 md:flex-none"
                            disabled
                        >
                            <GitCompareArrows />
                            Confronta
                        </Button>
                    )}
                </div>
            </div>
        </section>
    );
}

RatingsIndex.layout = {
    breadcrumbs: [{ title: 'Rating', href: index() }],
};
