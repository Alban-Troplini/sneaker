import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import type { FormEvent } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { RowLink } from '@/components/row-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { show } from '@/routes/articles';
import { edit, index } from '@/routes/products';
import { edit as editPrices } from '@/routes/products/prices';
import { update } from '@/routes/products/variants';
import type { ColorRow, SizeOption, VariantSummary } from '@/types';

type Props = {
    product: { id: number; name: string; brand: string };
    sizes: SizeOption[];
    colors: ColorRow[];
    variants: VariantSummary[];
};

const columns: Column<VariantSummary>[] = [
    {
        key: 'code',
        header: 'Codice',
        cell: (variant) => (
            <RowLink
                href={show(variant.code)}
                label={variant.code}
                action="Apri"
            />
        ),
    },
    { key: 'color', header: 'Colore', cell: (variant) => variant.color },
    { key: 'size', header: 'Taglia', cell: (variant) => variant.size },
    {
        key: 'active',
        header: 'Stato',
        cell: (variant) => (
            <Badge variant={variant.active ? 'default' : 'secondary'}>
                {variant.active ? 'Attiva' : 'Disattivata'}
            </Badge>
        ),
    },
];

export default function ProductVariants(props: Props) {
    const { product, variants, colors } = props;
    const active = variants.filter((variant) => variant.active).length;

    return (
        <>
            <Head title={`Colori e taglie di ${product.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={product.name}
                    description={`${product.brand} · ${active === 1 ? '1 variante attiva' : `${active} varianti attive`}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={edit(product.id)}>
                                    Scheda prodotto
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={editPrices(product.id)}>
                                    Prezzi e storico
                                </Link>
                            </Button>
                        </>
                    }
                />
                {/* La chiave fa ripartire la griglia dai dati appena salvati. */}
                <Grid key={JSON.stringify(colors)} {...props} />
                {variants.length > 0 && (
                    <section className="flex flex-col gap-3">
                        <h2 className="text-lg font-semibold">
                            Codici delle varianti
                        </h2>
                        <DataTable
                            columns={columns}
                            rows={variants}
                            rowKey={(variant) => variant.id}
                            caption="Codici delle varianti"
                        />
                    </section>
                )}
            </div>
        </>
    );
}

function Grid({ product, sizes, colors }: Props) {
    const { data, setData, errors, processing, submit } = useForm<{
        colors: ColorRow[];
    }>({
        colors:
            colors.length > 0
                ? colors
                : [{ original: null, name: '', size_ids: [] }],
    });
    // Gli errori arrivano con la posizione del colore: "colors.0.name".
    const messages: Record<string, string | undefined> = errors;

    const change = (position: number, changes: Partial<ColorRow>) => {
        setData(
            'colors',
            data.colors.map((color, index) =>
                index === position ? { ...color, ...changes } : color,
            ),
        );
    };

    const toggleSize = (position: number, color: ColorRow, sizeId: number) => {
        change(position, {
            size_ids: color.size_ids.includes(sizeId)
                ? color.size_ids.filter((id) => id !== sizeId)
                : [...color.size_ids, sizeId],
        });
    };

    // Di solito i colori di un modello hanno le stesse taglie: si parte da quelle.
    const addColor = () => {
        setData('colors', [
            ...data.colors,
            {
                original: null,
                name: '',
                size_ids: data.colors.at(-1)?.size_ids ?? [],
            },
        ]);
    };

    const removeColor = (position: number) => {
        setData(
            'colors',
            data.colors.filter((_, index) => index !== position),
        );
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(update(product.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="flex flex-col gap-4" noValidate>
            <p className="text-sm text-muted-foreground">
                Tocca le taglie disponibili per ogni colore. Una taglia tolta si
                disattiva e, se la rimetti, riprende il suo codice.
            </p>
            {data.colors.map((color, position) => (
                <fieldset
                    key={position}
                    className="flex min-w-0 flex-col gap-4 rounded-xl border bg-card p-4"
                >
                    <legend className="sr-only">
                        {color.name || 'Nuovo colore'}
                    </legend>
                    <div className="flex items-end gap-2">
                        <div className="max-w-xs flex-1">
                            <FormField
                                id={`color-${position}`}
                                label="Colore"
                                error={messages[`colors.${position}.name`]}
                            >
                                <Input
                                    id={`color-${position}`}
                                    autoComplete="off"
                                    value={color.name}
                                    onChange={(event) =>
                                        change(position, {
                                            name: event.target.value,
                                        })
                                    }
                                />
                            </FormField>
                        </div>
                        {color.original === null && data.colors.length > 1 && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="shrink-0"
                                aria-label={`Togli il colore ${color.name}`}
                                onClick={() => removeColor(position)}
                            >
                                <X />
                            </Button>
                        )}
                    </div>
                    <div
                        role="group"
                        aria-label={`Taglie ${color.name}`}
                        className="flex flex-wrap gap-2"
                    >
                        {sizes.map((size) => (
                            <SizeButton
                                key={size.id}
                                label={size.value}
                                selected={color.size_ids.includes(size.id)}
                                onClick={() =>
                                    toggleSize(position, color, size.id)
                                }
                            />
                        ))}
                    </div>
                    <InputError
                        message={messages[`colors.${position}.size_ids`]}
                    />
                </fieldset>
            ))}
            <InputError message={messages.colors} />
            <Button
                type="button"
                variant="outline"
                className="sm:self-start"
                onClick={addColor}
            >
                <Plus />
                Aggiungi colore
            </Button>
            <FormActions
                submitLabel="Salva colori e taglie"
                processing={processing}
                cancelHref={index()}
            />
        </form>
    );
}

function SizeButton({
    label,
    selected,
    onClick,
}: {
    label: string;
    selected: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={selected}
            onClick={onClick}
            className={cn(
                'h-11 min-w-11 rounded-md border px-3 text-sm font-medium tabular-nums transition-colors outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                selected
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'border-input hover:bg-accent',
            )}
        >
            {label}
        </button>
    );
}

ProductVariants.layout = {
    breadcrumbs: [{ title: 'Prodotti', href: index() }],
};
