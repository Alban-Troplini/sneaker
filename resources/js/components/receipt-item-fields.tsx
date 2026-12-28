import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { ProductFieldset } from '@/components/product-fieldset';
import { SizeQuantityGrid } from '@/components/size-quantity-grid';
import { Input } from '@/components/ui/input';
import { formatCents, formatPieces, inputToCents } from '@/lib/format';
import { toPieces } from '@/lib/stock';
import type { ReceiptProduct } from '@/types';

/** Un modello del carico: un costo e i pezzi arrivati di ogni variante. */
export type ReceiptItem = {
    /** Serve solo a React, per non scambiare i campi quando si toglie un articolo. */
    key: number;
    product_id: number;
    unit_cost: string;
    quantities: { variant_id: number; qty: string }[];
};

export function itemPieces(item: ReceiptItem): number {
    return item.quantities.reduce((sum, { qty }) => sum + toPieces(qty), 0);
}

export function itemTotalCents(item: ReceiptItem): number {
    return itemPieces(item) * (inputToCents(item.unit_cost) ?? 0);
}

type Props = {
    item: ReceiptItem;
    product: ReceiptProduct;
    position: number;
    supplierId: string;
    /** Appena aggiunto: si comincia dal costo. */
    autoFocus: boolean;
    errors: Record<string, string | undefined>;
    onChange: (changes: Partial<ReceiptItem>) => void;
    onRemove: () => void;
};

export function ReceiptItemFields({
    item,
    product,
    position,
    supplierId,
    autoFocus,
    errors,
    onChange,
    onRemove,
}: Props) {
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
        <ProductFieldset product={product} onRemove={onRemove}>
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
                        autoFocus={autoFocus}
                        value={item.unit_cost}
                        onChange={(event) =>
                            onChange({ unit_cost: event.target.value })
                        }
                    />
                </FormField>
            </div>
            <SizeQuantityGrid
                variants={product.variants}
                value={(id) =>
                    item.quantities.find((row) => row.variant_id === id)?.qty ??
                    ''
                }
                onChange={changeQty}
            />
            <InputError message={quantityError} />
            <p className="text-sm text-muted-foreground tabular-nums">
                {formatPieces(itemPieces(item))},{' '}
                {formatCents(itemTotalCents(item))}
            </p>
        </ProductFieldset>
    );
}
