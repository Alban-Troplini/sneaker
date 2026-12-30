import { t } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { ProductFieldset } from '@/components/product-fieldset';
import { ProductPicker } from '@/components/product-picker';
import { SizeQuantityGrid } from '@/components/size-quantity-grid';
import type { useStockItems } from '@/hooks/use-stock-items';
import { list } from '@/routes/articles';
import type { StockProduct, StockVariant } from '@/types';

type Props = {
    stock: ReturnType<typeof useStockItems>;
    errors: Record<string, string | undefined>;
    hint?: (variant: StockVariant) => string;
};

/** Gli articoli con i pezzi per taglia: scelti dall'elenco o letti con il lettore. */
export function StockItemsField({ stock, errors, hint }: Props) {
    const error = Object.entries(errors).find(([name]) =>
        name.startsWith('quantities'),
    )?.[1];

    return (
        <section className="flex flex-col gap-4">
            <h2 className="text-lg font-semibold">{t('Articoli')}</h2>
            {stock.items.map((item) => (
                <ProductFieldset
                    key={item.product.id}
                    product={item.product}
                    onRemove={() => stock.remove(item.product.id)}
                >
                    <SizeQuantityGrid
                        variants={item.product.variants}
                        value={(id) => stock.valueOf(item, id)}
                        onChange={(id, qty) =>
                            stock.change(item.product.id, id, qty)
                        }
                        hint={hint}
                        autoFocus={item.focus}
                    />
                </ProductFieldset>
            ))}
            <InputError message={error} />
            <ProductPicker<StockProduct>
                url={list.url}
                onSelect={stock.add}
                onScan={stock.scan}
                selectedIds={stock.items.map(({ product }) => product.id)}
                emptyText={t(
                    'Nessun articolo disponibile: servono prodotti attivi con colori e taglie.',
                )}
            />
        </section>
    );
}
