import { Head, Link, useForm } from '@inertiajs/react';
import { Truck } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FormActions } from '@/components/form-actions';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import type { ReceiptItem } from '@/components/receipt-item-fields';
import {
    itemPieces,
    itemTotalCents,
    ReceiptItemFields,
} from '@/components/receipt-item-fields';
import { ReceiptProductSearch } from '@/components/receipt-product-search';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { centsToInput, formatCents, formatPieces } from '@/lib/format';
import { index, show, store, update } from '@/routes/receipts';
import { create as createSupplier } from '@/routes/suppliers';
import type {
    EditedReceipt,
    LocationOption,
    ReceiptProduct,
    SupplierOption,
} from '@/types';

type Props = {
    receipt: EditedReceipt | null;
    products: ReceiptProduct[];
    suppliers: SupplierOption[];
    locations: LocationOption[];
    today: string;
};

export default function ReceiptForm(props: Props) {
    const title = props.receipt ? 'Modifica bozza' : 'Nuovo carico';

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description="Si salva in bozza: la merce entra in giacenza quando confermi il carico."
                />
                {props.suppliers.length > 0 ? (
                    <Fields {...props} />
                ) : (
                    <EmptyState
                        icon={Truck}
                        title="Prima serve un fornitore"
                        description="Crea il fornitore, poi torna qui per registrare la merce."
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

/** Tutte le varianti del modello, con i pezzi già scritti nella bozza. */
function quantitiesOf(
    product: ReceiptProduct,
    saved: { variant_id: number; qty: number }[] = [],
): ReceiptItem['quantities'] {
    return product.variants.map(({ id }) => ({
        variant_id: id,
        qty: saved.find((row) => row.variant_id === id)?.qty.toString() ?? '',
    }));
}

function Fields({ receipt, products, suppliers, locations, today }: Props) {
    const [known, setKnown] = useState(
        () => new Map(products.map((product) => [product.id, product])),
    );
    const { data, setData, errors, processing, submit } = useForm<{
        supplier_id: string;
        location_id: string;
        document_no: string;
        received_at: string;
        items: ReceiptItem[];
    }>({
        supplier_id: receipt ? String(receipt.supplier_id) : '',
        location_id: receipt ? String(receipt.location_id) : '',
        document_no: receipt?.document_no ?? '',
        received_at: receipt?.received_at ?? today,
        items: (receipt?.items ?? []).flatMap((item, key) => {
            const product = known.get(item.product_id);

            return product
                ? [
                      {
                          key,
                          product_id: product.id,
                          unit_cost: centsToInput(item.unit_cost_cents),
                          quantities: quantitiesOf(product, item.quantities),
                      },
                  ]
                : [];
        }),
    });
    // Gli errori arrivano con la posizione dell'articolo: "items.0.unit_cost".
    const messages: Record<string, string | undefined> = errors;

    // Lo stesso modello si può aggiungere due volte, se è arrivato a due costi.
    const add = (product: ReceiptProduct) => {
        const key = Math.max(-1, ...data.items.map((item) => item.key)) + 1;

        setKnown(new Map(known).set(product.id, product));
        setData('items', [
            ...data.items,
            {
                key,
                product_id: product.id,
                unit_cost: '',
                quantities: quantitiesOf(product),
            },
        ]);
    };

    const change = (key: number, changes: Partial<ReceiptItem>) => {
        setData(
            'items',
            data.items.map((item) =>
                item.key === key ? { ...item, ...changes } : item,
            ),
        );
    };

    const remove = (key: number) => {
        setData(
            'items',
            data.items.filter((item) => item.key !== key),
        );
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        submit(receipt ? update(receipt.id) : store());
    };

    const pieces = data.items.reduce((sum, item) => sum + itemPieces(item), 0);
    const total = data.items.reduce(
        (sum, item) => sum + itemTotalCents(item),
        0,
    );

    return (
        <form onSubmit={save} className="flex flex-col gap-6" noValidate>
            <div className="grid items-start gap-4 md:grid-cols-2 lg:grid-cols-4">
                <FormField
                    id="supplier_id"
                    label="Fornitore"
                    error={errors.supplier_id}
                >
                    <Select
                        value={data.supplier_id}
                        onValueChange={(value) => setData('supplier_id', value)}
                    >
                        <SelectTrigger id="supplier_id" className="w-full">
                            <SelectValue placeholder="Scegli un fornitore" />
                        </SelectTrigger>
                        <SelectContent>
                            {suppliers.map((supplier) => (
                                <SelectItem
                                    key={supplier.id}
                                    value={String(supplier.id)}
                                >
                                    {supplier.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField
                    id="location_id"
                    label="Dove arriva la merce"
                    error={errors.location_id}
                >
                    <Select
                        value={data.location_id}
                        onValueChange={(value) => setData('location_id', value)}
                    >
                        <SelectTrigger id="location_id" className="w-full">
                            <SelectValue placeholder="Scegli la sede" />
                        </SelectTrigger>
                        <SelectContent>
                            {locations.map((location) => (
                                <SelectItem
                                    key={location.id}
                                    value={String(location.id)}
                                >
                                    {location.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField
                    id="received_at"
                    label="Data di arrivo"
                    error={errors.received_at}
                >
                    <Input
                        id="received_at"
                        type="date"
                        max={today}
                        value={data.received_at}
                        onChange={(event) =>
                            setData('received_at', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    id="document_no"
                    label="Documento (facoltativo)"
                    hint="Numero del DDT o della fattura"
                    error={errors.document_no}
                >
                    <Input
                        id="document_no"
                        autoComplete="off"
                        value={data.document_no}
                        onChange={(event) =>
                            setData('document_no', event.target.value)
                        }
                    />
                </FormField>
            </div>
            <section className="flex flex-col gap-4">
                <h2 className="text-lg font-semibold">Articoli</h2>
                {data.items.map((item, position) => {
                    const product = known.get(item.product_id);

                    return (
                        product && (
                            <ReceiptItemFields
                                key={item.key}
                                item={item}
                                product={product}
                                position={position}
                                supplierId={data.supplier_id}
                                errors={messages}
                                onChange={(changes) =>
                                    change(item.key, changes)
                                }
                                onRemove={() => remove(item.key)}
                            />
                        )
                    );
                })}
                <ReceiptProductSearch onSelect={add} />
                <InputError message={errors.items} />
            </section>
            {data.items.length > 0 && (
                <p className="font-medium tabular-nums">
                    Totale: {formatPieces(pieces)}, {formatCents(total)} senza
                    IVA
                </p>
            )}
            <FormActions
                submitLabel="Salva bozza"
                processing={processing}
                cancelHref={receipt ? show(receipt.id) : index()}
            />
        </form>
    );
}

ReceiptForm.layout = {
    breadcrumbs: [{ title: 'Carichi', href: index() }],
};
