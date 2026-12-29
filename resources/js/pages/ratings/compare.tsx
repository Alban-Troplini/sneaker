import { Head, Link } from '@inertiajs/react';
import { ArrowUp, GitCompareArrows } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Price } from '@/components/price';
import { ProductPhoto } from '@/components/product-photo';
import { Average, Defects, DefectsNote } from '@/components/rating-figures';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatAverageCost, formatCents, formatPercent } from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/products/ratings';
import { compare, index } from '@/routes/ratings';
import type {
    ComparedCriterion,
    ComparedProduct,
    ProductMargin,
} from '@/types';

type Props = {
    /** Perché il confronto non si può fare; allora non c'è altro. */
    problem: string | null;
    products: ComparedProduct[];
    criteria: ComparedCriterion[];
    best_average: number[];
    /** Gli id nell'indirizzo, per tornare all'elenco con gli stessi prodotti. */
    chosen: string;
    reliable_from: number;
};

type Row = {
    key: string;
    label: string;
    cell: (product: ComparedProduct) => ReactNode;
    best?: number[];
};

export default function RatingsCompare({
    problem,
    products,
    criteria,
    best_average: bestAverage,
    chosen,
    reliable_from: reliableFrom,
}: Props) {
    const back = index({ query: { scelti: chosen } });

    if (problem !== null) {
        return (
            <>
                <Head title="Confronto" />
                <div className="flex flex-col gap-6 p-4 md:p-6">
                    <PageHeader title="Confronto" />
                    <EmptyState
                        icon={GitCompareArrows}
                        title="Questo confronto non si può fare"
                        description={problem}
                        action={
                            <Button size="lg" asChild>
                                <Link href={back}>Scegli i prodotti</Link>
                            </Button>
                        }
                    />
                </div>
            </>
        );
    }

    const votes: Row[] = criteria.map((criterion) => ({
        key: String(criterion.id),
        label: criterion.name,
        cell: ({ id }) => <Vote score={criterion.scores[id] ?? null} />,
        best: criterion.best,
    }));
    const summary: Row[] = [
        {
            key: 'average',
            label: 'Media',
            cell: ({ score }) => <Average score={score} />,
            best: bestAverage,
        },
        {
            key: 'defects',
            label: 'Resi per difetto',
            cell: ({ defects }) => <Defects defects={defects} />,
        },
    ];
    const costs: Row[] = products.some(({ margin }) => margin !== undefined)
        ? [
              {
                  key: 'cost',
                  label: 'Costo medio senza IVA',
                  cell: ({ margin }) => margin && <Cost margin={margin} />,
              },
              {
                  key: 'margin',
                  label: 'Margine senza IVA',
                  cell: ({ margin }) => margin && <Margin margin={margin} />,
              },
          ]
        : [];
    const uneven =
        new Set(
            products.map(({ id }) =>
                criteria
                    .filter(({ scores }) => (scores[id] ?? null) !== null)
                    .map((criterion) => criterion.id)
                    .join(),
            ),
        ).size > 1;

    return (
        <>
            <Head title={products.map(({ name }) => name).join(' e ')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Confronto"
                    description="Voti da 1 a 5. L'indirizzo di questa pagina si può salvare e riaprire."
                    actions={
                        <Button size="lg" variant="outline" asChild>
                            <Link href={back}>Cambia prodotti</Link>
                        </Button>
                    }
                />
                {uneven && (
                    <p className="rounded-xl bg-warning p-4 text-sm text-warning-foreground">
                        Non tutti i prodotti sono votati sugli stessi criteri:
                        le medie non si possono confrontare del tutto.
                    </p>
                )}
                <Cards products={products} groups={[votes, summary, costs]} />
                <Table products={products} groups={[votes, summary, costs]} />
                <DefectsNote reliableFrom={reliableFrom} />
            </div>
        </>
    );
}

type GroupProps = { products: ComparedProduct[]; groups: Row[][] };

/**
 * Telefono e tablet: un riquadro per ogni criterio, con il nome del prodotto
 * accanto a ogni voto. Non c'è niente da scorrere di lato.
 */
function Cards({ products, groups }: GroupProps) {
    return (
        <div className="flex flex-col gap-4 lg:hidden">
            <ul
                className="grid gap-3 md:grid-cols-2"
                aria-label="Prodotti a confronto"
            >
                {products.map((product) => (
                    <li
                        key={product.id}
                        className="flex items-center gap-3 rounded-xl border bg-card p-3"
                    >
                        <ProductPhoto
                            url={product.photo_url}
                            className="size-20"
                        />
                        <Heading product={product} />
                    </li>
                ))}
            </ul>
            {groups.map(
                (rows, position) =>
                    rows.length > 0 && (
                        <div key={position} className="flex flex-col gap-3">
                            {rows.map((row) => (
                                <section
                                    key={row.key}
                                    aria-label={row.label}
                                    className="rounded-xl border bg-card"
                                >
                                    <h2 className="border-b px-4 py-2 font-medium wrap-anywhere">
                                        {row.label}
                                    </h2>
                                    <dl className="divide-y">
                                        {products.map((product) => (
                                            <div
                                                key={product.id}
                                                className={cn(
                                                    'flex min-h-11 items-center justify-between gap-3 px-4 py-2 text-sm last:rounded-b-xl',
                                                    isBest(row, product) &&
                                                        'bg-success',
                                                )}
                                            >
                                                <dt className="min-w-24 flex-1 wrap-anywhere">
                                                    {product.name}
                                                </dt>
                                                <dd className="flex flex-wrap items-center justify-end gap-2 text-right">
                                                    <Highest
                                                        show={isBest(
                                                            row,
                                                            product,
                                                        )}
                                                    />
                                                    {row.cell(product)}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </section>
                            ))}
                        </div>
                    ),
            )}
        </div>
    );
}

/** PC: una colonna per prodotto, con i nomi che restano in alto. */
function Table({ products, groups }: GroupProps) {
    return (
        <table className="hidden w-full table-fixed border-separate border-spacing-0 rounded-xl border text-sm lg:table">
            <caption className="sr-only">
                Voti, prezzi e resi dei prodotti a confronto
            </caption>
            <thead>
                <tr>
                    <td className="sticky top-0 z-1 w-40 rounded-tl-xl border-b bg-background" />
                    {products.map((product) => (
                        <th
                            key={product.id}
                            scope="col"
                            className="sticky top-0 z-1 border-b bg-background p-4 text-left align-top font-normal last:rounded-tr-xl"
                        >
                            <ProductPhoto
                                url={product.photo_url}
                                className="mb-2 size-20"
                            />
                            <Heading product={product} />
                        </th>
                    ))}
                </tr>
            </thead>
            {groups.map(
                (rows, position) =>
                    rows.length > 0 && (
                        <tbody key={position}>
                            {rows.map((row, at) => (
                                <tr key={row.key}>
                                    <th
                                        scope="row"
                                        className={cn(
                                            'px-4 py-3 text-left font-medium wrap-anywhere',
                                            separator(position, at),
                                        )}
                                    >
                                        {row.label}
                                    </th>
                                    {products.map((product) => (
                                        <td
                                            key={product.id}
                                            className={cn(
                                                'px-4 py-3',
                                                separator(position, at),
                                                isBest(row, product) &&
                                                    'bg-success',
                                            )}
                                        >
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 *:justify-start">
                                                {row.cell(product)}
                                                <Highest
                                                    show={isBest(row, product)}
                                                />
                                            </div>
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    ),
            )}
        </table>
    );
}

/** Una riga più marcata tra voti, totali e costi. */
function separator(group: number, row: number): string {
    if (row > 0) {
        return 'border-t';
    }

    return group > 0 ? 'border-t-2' : '';
}

function isBest({ best }: Row, { id }: ComparedProduct): boolean {
    return best?.includes(id) ?? false;
}

function Highest({ show }: { show: boolean }) {
    return (
        show && (
            <span className="inline-flex items-center gap-1 text-xs font-semibold whitespace-nowrap text-success-foreground">
                <ArrowUp className="size-3.5" aria-hidden="true" />
                Più alto
            </span>
        )
    );
}

function Heading({ product }: { product: ComparedProduct }) {
    const { price } = product;

    return (
        <div className="min-w-0 space-y-1 text-sm">
            <RowLink
                href={edit(product.id)}
                label={product.name}
                detail={product.brand}
                action="Voti di"
            />
            <p>
                {price.up_to_cents !== null && 'da '}
                <Price price={price} />
                {price.up_to_cents !== null &&
                    ` a ${formatCents(price.up_to_cents)}`}
            </p>
            {price.promotion && (
                <p className="text-xs wrap-anywhere text-muted-foreground">
                    {price.promotion}
                </p>
            )}
            {!product.active && <Badge variant="secondary">Disattivato</Badge>}
        </div>
    );
}

function Vote({ score }: { score: number | null }) {
    return score === null ? (
        <span className="text-muted-foreground">Non votato</span>
    ) : (
        <span className="text-base font-semibold tabular-nums">{score}</span>
    );
}

function Cost({ margin }: { margin: ProductMargin }) {
    if (margin.average_cost === null) {
        return <Unknown />;
    }

    return (
        <span className="tabular-nums">
            {formatAverageCost(margin.average_cost)}
            {margin.known < margin.variants && (
                <span className="block text-xs text-muted-foreground">
                    noto per {margin.known} varianti su {margin.variants}
                </span>
            )}
        </span>
    );
}

function Margin({ margin }: { margin: ProductMargin }) {
    if (margin.margin_cents === null || margin.margin_tenths === null) {
        return <Unknown />;
    }

    return (
        <span
            className={cn(
                'tabular-nums',
                margin.margin_cents < 0 && 'text-destructive-foreground',
            )}
        >
            {formatCents(margin.margin_cents)}{' '}
            <span className="whitespace-nowrap">
                ({formatPercent(margin.margin_tenths)})
            </span>
        </span>
    );
}

function Unknown() {
    return <span className="text-muted-foreground">Costo non conosciuto</span>;
}

RatingsCompare.layout = {
    breadcrumbs: [
        { title: 'Rating', href: index() },
        { title: 'Confronto', href: compare() },
    ],
};
