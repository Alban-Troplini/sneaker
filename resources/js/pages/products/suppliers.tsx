import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Truck, X } from 'lucide-react';
import type { FormEvent } from 'react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { ProductLinks } from '@/components/product-links';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { centsToInput, formatCents, inputToCents } from '@/lib/format';
import { addVat, removeVat } from '@/lib/vat';
import { index } from '@/routes/products';
import { update } from '@/routes/products/suppliers';
import { create as createSupplier } from '@/routes/suppliers';
import type { SupplierOffer, SupplierOption } from '@/types';

type Props = {
    product: { id: number; name: string; brand: string; vat_rate: number };
    offers: SupplierOffer[];
    suppliers: SupplierOption[];
};

type OfferRow = {
    /** Serve solo a React, per non scambiare i campi quando si toglie una riga. */
    key: number;
    supplier_id: string;
    supplier_code: string;
    /** Senza IVA: è l'unico costo che si salva. */
    last_cost: string;
    /** Solo per scrivere e leggere il costo con IVA: si ricava dall'altro. */
    cost_with_vat: string;
    lead_days: string;
    min_qty: string;
};

const EMPTY_ROW = {
    supplier_id: '',
    supplier_code: '',
    last_cost: '',
    cost_with_vat: '',
    lead_days: '',
    min_qty: '',
};

const columnsFor = (vatRate: number): Column<SupplierOffer>[] => [
    {
        key: 'name',
        header: 'Fornitore',
        cell: (offer) => (
            <div className="flex flex-col items-start gap-1">
                <span className="wrap-anywhere">{offer.name}</span>
                {offer.supplier_code && (
                    <span className="text-xs font-normal wrap-anywhere text-muted-foreground">
                        Codice {offer.supplier_code}
                    </span>
                )}
                {!offer.active && (
                    <Badge variant="secondary">Disattivato</Badge>
                )}
            </div>
        ),
    },
    {
        key: 'cost',
        header: 'Costo senza IVA',
        numeric: true,
        cell: (offer) =>
            offer.last_cost_cents === null ? (
                '—'
            ) : (
                <div className="flex flex-col items-end gap-1">
                    {formatCents(offer.last_cost_cents)}
                    <span className="text-xs text-muted-foreground">
                        {formatCents(addVat(offer.last_cost_cents, vatRate))}{' '}
                        con IVA
                    </span>
                    <Difference cents={offer.difference_cents} />
                </div>
            ),
    },
    {
        key: 'lead_days',
        header: 'Consegna',
        numeric: true,
        cell: (offer) => {
            if (offer.lead_days === null) {
                return '—';
            }

            return offer.lead_days === 1
                ? '1 giorno'
                : `${offer.lead_days} giorni`;
        },
    },
    {
        key: 'min_qty',
        header: 'Quantità minima',
        numeric: true,
        cell: (offer) => offer.min_qty ?? '—',
    },
];

/** Quanto costa in più rispetto al fornitore più conveniente. */
function Difference({ cents }: { cents: number | null }) {
    if (cents === null) {
        return null;
    }

    return cents === 0 ? (
        <Badge>Più basso</Badge>
    ) : (
        <span className="text-xs text-muted-foreground">
            +{formatCents(cents)} sul più basso
        </span>
    );
}

export default function ProductSuppliers(props: Props) {
    const { product, offers, suppliers } = props;

    return (
        <>
            <Head title={`Fornitori di ${product.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={product.name}
                    description={`${product.brand} · Costi per pezzo, IVA ${product.vat_rate}%`}
                    actions={
                        <ProductLinks
                            productId={product.id}
                            current="suppliers"
                        />
                    }
                />
                {offers.length > 0 && (
                    <section className="flex flex-col gap-3">
                        <h2 className="text-lg font-semibold">
                            Confronto dei costi
                        </h2>
                        <DataTable
                            columns={columnsFor(product.vat_rate)}
                            rows={offers}
                            rowKey={(offer) => offer.supplier_id}
                            caption="Confronto dei costi"
                        />
                    </section>
                )}
                {suppliers.length > 0 ? (
                    // La chiave fa ripartire i campi dai dati appena salvati.
                    <Fields key={JSON.stringify(offers)} {...props} />
                ) : (
                    <EmptyState
                        icon={Truck}
                        title="Prima serve un fornitore"
                        description="Crea il fornitore, poi torna qui per scrivere il suo costo."
                        action={
                            <Button asChild>
                                <Link href={createSupplier()}>
                                    Nuovo fornitore
                                </Link>
                            </Button>
                        }
                    />
                )}
            </div>
        </>
    );
}

function Fields({ product, offers, suppliers }: Props) {
    const { data, setData, errors, processing, submit } = useForm<{
        suppliers: OfferRow[];
    }>({
        suppliers:
            offers.length > 0
                ? offers.map((offer, key) => ({
                      key,
                      supplier_id: String(offer.supplier_id),
                      supplier_code: offer.supplier_code ?? '',
                      last_cost:
                          offer.last_cost_cents === null
                              ? ''
                              : centsToInput(offer.last_cost_cents),
                      cost_with_vat:
                          offer.last_cost_cents === null
                              ? ''
                              : centsToInput(
                                    addVat(
                                        offer.last_cost_cents,
                                        product.vat_rate,
                                    ),
                                ),
                      lead_days: offer.lead_days?.toString() ?? '',
                      min_qty: offer.min_qty?.toString() ?? '',
                  }))
                : [{ key: 0, ...EMPTY_ROW }],
    });
    // Gli errori arrivano con la posizione della riga: "suppliers.0.last_cost".
    const messages: Record<string, string | undefined> = errors;
    const chosen = data.suppliers.map((row) => row.supplier_id);

    const change = (position: number, changes: Partial<OfferRow>) => {
        setData(
            'suppliers',
            data.suppliers.map((row, index) =>
                index === position ? { ...row, ...changes } : row,
            ),
        );
    };

    const changeCost = (position: number, value: string) => {
        const cents = inputToCents(value);

        change(position, {
            last_cost: value,
            cost_with_vat:
                cents === null
                    ? ''
                    : centsToInput(addVat(cents, product.vat_rate)),
        });
    };

    // Un testo non valido passa così com'è: l'errore arriva dal server come per l'altro campo.
    const changeCostWithVat = (position: number, value: string) => {
        const cents = inputToCents(value);

        change(position, {
            cost_with_vat: value,
            last_cost:
                cents === null
                    ? value
                    : centsToInput(removeVat(cents, product.vat_rate)),
        });
    };

    const add = () => {
        const key = Math.max(-1, ...data.suppliers.map((row) => row.key)) + 1;
        setData('suppliers', [...data.suppliers, { key, ...EMPTY_ROW }]);
    };

    const remove = (position: number) => {
        setData(
            'suppliers',
            data.suppliers.filter((_, index) => index !== position),
        );
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(update(product.id), { preserveScroll: true });
    };

    const textField = (
        position: number,
        field: Exclude<keyof OfferRow, 'key' | 'supplier_id'>,
        label: string,
        inputMode: 'text' | 'decimal' | 'numeric',
        onChange = (value: string) => change(position, { [field]: value }),
    ) => {
        const id = `${field}-${position}`;

        return (
            <FormField
                id={id}
                label={label}
                error={messages[`suppliers.${position}.${field}`]}
            >
                <Input
                    id={id}
                    inputMode={inputMode}
                    autoComplete="off"
                    value={data.suppliers[position]?.[field] ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                />
            </FormField>
        );
    };

    return (
        <form onSubmit={save} className="flex flex-col gap-4" noValidate>
            <div className="space-y-1">
                <h2 className="text-lg font-semibold">
                    Fornitori del prodotto
                </h2>
                <p className="text-sm text-muted-foreground">
                    Solo il fornitore è obbligatorio: gli altri dati si possono
                    aggiungere dopo. Scrivi il costo con o senza IVA: l'altro si
                    calcola da solo.
                </p>
            </div>
            {data.suppliers.map((row, position) => {
                const name = suppliers.find(
                    (supplier) => String(supplier.id) === row.supplier_id,
                )?.name;

                return (
                    <fieldset
                        key={row.key}
                        className="flex min-w-0 flex-col gap-4 rounded-xl border bg-card p-4"
                    >
                        <legend className="sr-only">
                            {name ?? 'Nuovo fornitore del prodotto'}
                        </legend>
                        <div className="flex items-start gap-2">
                            <div className="max-w-md min-w-0 flex-1">
                                <FormField
                                    id={`supplier-${position}`}
                                    label="Fornitore"
                                    error={
                                        messages[
                                            `suppliers.${position}.supplier_id`
                                        ]
                                    }
                                >
                                    <Select
                                        value={row.supplier_id}
                                        onValueChange={(value) =>
                                            change(position, {
                                                supplier_id: value,
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            id={`supplier-${position}`}
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Scegli un fornitore" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {suppliers.map((supplier) => {
                                                const id = String(supplier.id);

                                                return (
                                                    <SelectItem
                                                        key={id}
                                                        value={id}
                                                        disabled={
                                                            id !==
                                                                row.supplier_id &&
                                                            chosen.includes(id)
                                                        }
                                                    >
                                                        {supplier.name}
                                                    </SelectItem>
                                                );
                                            })}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="mt-5.5 ml-auto shrink-0"
                                aria-label={`Togli ${name ?? 'il fornitore'}`}
                                onClick={() => remove(position)}
                            >
                                <X />
                            </Button>
                        </div>
                        <div className="grid grid-cols-2 items-start gap-4 lg:grid-cols-5">
                            <div className="col-span-2 lg:col-span-1">
                                {textField(
                                    position,
                                    'supplier_code',
                                    'Codice fornitore',
                                    'text',
                                )}
                            </div>
                            {textField(
                                position,
                                'last_cost',
                                'Costo senza IVA',
                                'decimal',
                                (value) => changeCost(position, value),
                            )}
                            {textField(
                                position,
                                'cost_with_vat',
                                'Costo con IVA',
                                'decimal',
                                (value) => changeCostWithVat(position, value),
                            )}
                            {textField(
                                position,
                                'lead_days',
                                'Giorni di consegna',
                                'numeric',
                            )}
                            {textField(
                                position,
                                'min_qty',
                                'Quantità minima',
                                'numeric',
                            )}
                        </div>
                    </fieldset>
                );
            })}
            {data.suppliers.length < suppliers.length && (
                <Button
                    type="button"
                    variant="outline"
                    className="sm:self-start"
                    onClick={add}
                >
                    <Plus />
                    Aggiungi fornitore
                </Button>
            )}
            <FormActions
                submitLabel="Salva fornitori"
                processing={processing}
                cancelHref={index()}
            />
        </form>
    );
}

ProductSuppliers.layout = {
    breadcrumbs: [{ title: 'Prodotti', href: index() }],
};
