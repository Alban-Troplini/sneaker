import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { LowestPrice, Price } from '@/components/price';
import { ProductLinks } from '@/components/product-links';
import { PromotionStatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { centsToInput, formatCents, formatDateTime } from '@/lib/format';
import { index } from '@/routes/products';
import { update } from '@/routes/products/prices';
import { edit as editPromotion } from '@/routes/promotions';
import type {
    PaginationData,
    PriceChange,
    ProductPromotion,
    VariantPrice,
} from '@/types';

type Props = {
    product: {
        id: number;
        name: string;
        brand: string;
        base_price_cents: number;
    };
    variants: VariantPrice[];
    /** In corso e già decise, dalla più vicina. */
    promotions: ProductPromotion[];
    history: PriceChange[];
    pagination: PaginationData;
};

const columns: Column<PriceChange>[] = [
    {
        key: 'variant',
        header: 'Prezzo di',
        cell: (change) => (
            <>
                {change.variant ?? 'Prezzo base'}
                {change.promotion && (
                    <span className="block min-w-24 text-xs font-normal wrap-break-word text-success-foreground">
                        Promozione {change.promotion}
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'price',
        header: 'Prezzo',
        numeric: true,
        cell: (change) => formatCents(change.price_cents),
    },
    {
        key: 'from',
        header: 'Dal',
        cell: (change) => formatDateTime(change.valid_from),
    },
    {
        key: 'to',
        header: 'Al',
        cell: (change) => (
            <>
                {change.in_force && <Badge>In vigore</Badge>}
                {change.valid_to && (
                    <span className="block">
                        {change.in_force && 'fino al '}
                        {formatDateTime(change.valid_to)}
                    </span>
                )}
            </>
        ),
    },
    {
        key: 'user',
        header: 'Scritto da',
        cell: (change) => change.user ?? 'Prezzo iniziale',
    },
];

export default function ProductPrices(props: Props) {
    const { product, variants, promotions, history, pagination } = props;

    return (
        <>
            <Head title={`Prezzi di ${product.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={product.name}
                    description={`${product.brand} · Prezzi IVA inclusa`}
                    actions={
                        <ProductLinks productId={product.id} current="prices" />
                    }
                />
                {promotions.length > 0 && <Promotions rows={promotions} />}
                {/* La chiave fa ripartire i campi dai prezzi appena salvati. */}
                <Fields
                    key={JSON.stringify([product.base_price_cents, variants])}
                    {...props}
                />
                <section className="flex flex-col gap-3">
                    <h2 className="text-lg font-semibold">Storico</h2>
                    <DataTable
                        columns={columns}
                        rows={history}
                        rowKey={(change) => change.id}
                        caption="Storico dei prezzi"
                    />
                    <Pagination pagination={pagination} keepState />
                </section>
            </div>
        </>
    );
}

/** Il prezzo da pagare adesso o tra poco: il listino sta nei campi sotto. */
function Promotions({ rows }: { rows: ProductPromotion[] }) {
    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-lg font-semibold">Promozioni</h2>
            <ul className="grid gap-3 lg:grid-cols-2">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="flex items-start justify-between gap-4 rounded-xl border bg-card p-4"
                    >
                        <div className="min-w-0 text-sm">
                            <p className="flex flex-wrap items-center gap-2">
                                <Link
                                    href={editPromotion(row.promotion_id)}
                                    className="inline-flex min-h-11 items-center font-medium wrap-anywhere text-primary underline underline-offset-4"
                                >
                                    {row.name}
                                </Link>
                                <PromotionStatusBadge
                                    status={row.running ? 'in_corso' : 'futura'}
                                />
                            </p>
                            <p>{row.variant ?? 'Prezzo base'}</p>
                            <p className="text-muted-foreground">
                                Dal {formatDateTime(row.valid_from)} al{' '}
                                {formatDateTime(row.valid_to)}
                            </p>
                            {row.running && (
                                <p className="text-muted-foreground">
                                    <LowestPrice lowest={row.lowest} />
                                </p>
                            )}
                        </div>
                        <p className="text-right text-lg">
                            <Price price={row} stacked />
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function Fields({ product, variants }: Props) {
    const { data, setData, errors, processing, submit } = useForm({
        base_price: centsToInput(product.base_price_cents),
        variants: variants.map((variant) => ({
            id: variant.id,
            price:
                variant.price_cents === null
                    ? ''
                    : centsToInput(variant.price_cents),
        })),
    });
    // Gli errori arrivano con la posizione della variante: "variants.0.price".
    const messages: Record<string, string | undefined> = errors;
    const colors = [...new Set(variants.map((variant) => variant.color))];

    const changeVariant = (id: number, price: string) => {
        setData(
            'variants',
            data.variants.map((row) => (row.id === id ? { id, price } : row)),
        );
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(update(product.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="flex flex-col gap-4" noValidate>
            <div className="max-w-xs">
                <FormField
                    id="base_price"
                    label="Prezzo base in euro"
                    hint="Per esempio 129,90"
                    error={errors.base_price}
                >
                    <Input
                        id="base_price"
                        inputMode="decimal"
                        autoComplete="off"
                        value={data.base_price}
                        onChange={(event) =>
                            setData('base_price', event.target.value)
                        }
                    />
                </FormField>
            </div>
            <p className="text-sm text-muted-foreground">
                {variants.length > 0
                    ? 'Scrivi un prezzo solo alle varianti che costano diversamente. Se il campo è vuoto vale il prezzo base.'
                    : 'Quando il prodotto avrà colori e taglie, qui potrai dare un prezzo diverso alle singole varianti.'}
            </p>
            {colors.map((color) => (
                <fieldset
                    key={color}
                    className="min-w-0 rounded-xl border bg-card p-4"
                >
                    <legend className="sr-only">{color}</legend>
                    <p
                        aria-hidden="true"
                        className="mb-3 font-medium wrap-anywhere"
                    >
                        {color}
                    </p>
                    <div className="grid grid-cols-2 items-start gap-4 md:grid-cols-4 xl:grid-cols-6">
                        {variants.map(
                            (variant, position) =>
                                variant.color === color && (
                                    <FormField
                                        key={variant.id}
                                        id={`variant-${variant.id}`}
                                        label={`Taglia ${variant.size}`}
                                        error={
                                            messages[
                                                `variants.${position}.price`
                                            ]
                                        }
                                    >
                                        <Input
                                            id={`variant-${variant.id}`}
                                            inputMode="decimal"
                                            autoComplete="off"
                                            placeholder="Base"
                                            value={
                                                data.variants[position]
                                                    ?.price ?? ''
                                            }
                                            onChange={(event) =>
                                                changeVariant(
                                                    variant.id,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                ),
                        )}
                    </div>
                </fieldset>
            ))}
            <FormActions
                submitLabel="Salva prezzi"
                processing={processing}
                cancelHref={index()}
            />
        </form>
    );
}

ProductPrices.layout = {
    breadcrumbs: [{ title: 'Prodotti', href: index() }],
};
