import { t } from '@/lib/i18n';
import { Price } from '@/components/price';
import { Button } from '@/components/ui/button';
import { byColor, stockAt } from '@/lib/stock';
import type { StockProduct, StockVariant } from '@/types';

type Props = {
    product: StockProduct;
    shopId: number;
    onSelect: (variant: StockVariant) => void;
};

/** Le taglie in vendita: ogni tocco aggiunge un pezzo. */
export function SizeButtons({ product, shopId, onSelect }: Props) {
    const variants = product.variants.filter(({ active }) => active);

    return (
        <div className="flex flex-col gap-3 px-4 pt-1 pb-4">
            {byColor({ variants }).map(({ color, variants: sizes }) => (
                <div
                    key={color}
                    role="group"
                    aria-label={color}
                    className="flex flex-col gap-2"
                >
                    <p className="text-sm font-medium wrap-anywhere">{color}</p>
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(6.5rem,1fr))] gap-2">
                        {sizes.map((variant) => {
                            const qty = stockAt(variant, shopId);

                            return (
                                <Button
                                    key={variant.id}
                                    type="button"
                                    variant="outline"
                                    className="h-auto min-h-13 flex-col items-start gap-0 px-3 py-1.5"
                                    aria-label={t(
                                        'Aggiungi :name :color :size, :qty in negozio',
                                        {
                                            name: product.name,
                                            color,
                                            size: variant.size,
                                            qty,
                                        },
                                    )}
                                    onClick={() => onSelect(variant)}
                                >
                                    <span className="flex w-full items-baseline justify-between gap-1">
                                        <span className="text-base font-semibold">
                                            {variant.size}
                                        </span>
                                        {variant.price_cents !==
                                            product.price_cents && (
                                            <span className="text-xs tabular-nums">
                                                <Price
                                                    price={variant}
                                                    stacked
                                                />
                                            </span>
                                        )}
                                    </span>
                                    <span className="text-xs font-normal text-muted-foreground tabular-nums">
                                        {t(':qty in negozio', { qty })}
                                    </span>
                                </Button>
                            );
                        })}
                    </div>
                </div>
            ))}
        </div>
    );
}
