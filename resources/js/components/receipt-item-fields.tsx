import { X } from 'lucide-react';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatCents, formatPieces, inputToCents } from '@/lib/format';
import type { ReceiptProduct } from '@/types';

/** Un modello del carico: un costo e i pezzi arrivati di ogni variante. */
export type ReceiptItem = {
    /** Serve solo a React, per non scambiare i campi quando si toglie un articolo. */
    key: number;
    product_id: number;
    unit_cost: string;
    quantities: { variant_id: number; qty: string }[];
};

/** Un testo che non è un numero intero vale zero: l'errore arriva dal server. */
export function itemPieces(item: ReceiptItem): number {
    return item.quantities.reduce(
        (sum, { qty }) => sum + (/^\d+$/.test(qty.trim()) ? Number(qty) : 0),
        0,
    );
}

export function itemTotalCents(item: ReceiptItem): number {
    return itemPieces(item) * (inputToCents(item.unit_cost) ?? 0);
}

type Props = {
    item: ReceiptItem;
    product: ReceiptProduct;
    position: number;
    supplierId: string;
    errors: Record<string, string | undefined>;
    onChange: (changes: Partial<ReceiptItem>) => void;
    onRemove: () => void;
};

export function ReceiptItemFields({
    item,
    product,
    position,
    supplierId,
    errors,
    onChange,
    onRemove,
}: Props) {
    const colors = [...new Set(product.variants.map(({ color }) => color))];
    const lastCost = product.last_costs.find(
        ({ supplier_id }) => String(supplier_id) === supplierId,
    );
    const quantityError = Object.entries(errors).find(([name]) =>
        name.startsWith(`items.${position}.quantities`),
    )?.[1];
    const costId = `cost-${item.key}`;

    const changeQty = (variantId: number, qty: string) => {
        onChange({
            quantities: item.quantities.map((row) =>
                row.variant_id === variantId ? { ...row, qty } : row,
            ),
        });
    };

    return (
        <fieldset className="flex min-w-0 flex-col gap-4 rounded-xl border bg-card p-4">
            <legend className="sr-only">{product.name}</legend>
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-medium wrap-anywhere">{product.name}</p>
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        {product.brand}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="shrink-0"
                    aria-label={`Togli ${product.name}`}
                    onClick={onRemove}
                >
                    <X />
                </Button>
            </div>
            <div className="max-w-xs">
                <FormField
                    id={costId}
                    label="Costo per pezzo, senza IVA"
                    hint={
                        lastCost &&
                        `Ultimo costo di questo fornitore: ${formatCents(lastCost.cents)}`
                    }
                    error={errors[`items.${position}.unit_cost`]}
                >
                    <Input
                        id={costId}
                        inputMode="decimal"
                        autoComplete="off"
                        value={item.unit_cost}
                        onChange={(event) =>
                            onChange({ unit_cost: event.target.value })
                        }
                    />
                </FormField>
            </div>
            {colors.map((color) => (
                <div
                    key={color}
                    role="group"
                    aria-label={`Pezzi ${color}`}
                    className="flex flex-col gap-2"
                >
                    <p className="text-sm font-medium wrap-anywhere">{color}</p>
                    <div className="flex flex-wrap gap-2">
                        {product.variants
                            .filter((variant) => variant.color === color)
                            .map(({ id, size }) => (
                                <label
                                    key={id}
                                    className="flex w-14 flex-col gap-1 text-center text-xs text-muted-foreground"
                                >
                                    {size}
                                    <Input
                                        inputMode="numeric"
                                        autoComplete="off"
                                        aria-label={`Pezzi ${color} ${size}`}
                                        className="px-1 text-center text-foreground tabular-nums"
                                        value={
                                            item.quantities.find(
                                                (row) => row.variant_id === id,
                                            )?.qty ?? ''
                                        }
                                        onChange={(event) =>
                                            changeQty(id, event.target.value)
                                        }
                                    />
                                </label>
                            ))}
                    </div>
                </div>
            ))}
            <InputError message={quantityError} />
            <p className="text-sm text-muted-foreground tabular-nums">
                {formatPieces(itemPieces(item))},{' '}
                {formatCents(itemTotalCents(item))}
            </p>
        </fieldset>
    );
}
