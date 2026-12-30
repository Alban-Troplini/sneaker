import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Price } from '@/components/price';
import { byColor, formatStock, stockAt } from '@/lib/stock';
import { cn } from '@/lib/utils';
import { show } from '@/routes/articles';
import type { StockLocation, StockProduct } from '@/types';

type Props = {
    product: StockProduct;
    locations: StockLocation[];
    /** La taglia aperta in questo momento, messa in evidenza. */
    currentId?: number;
};

/** I pezzi di ogni taglia, sede per sede: "0 in negozio, 3 in magazzino". */
export function StockBySize({ product, locations, currentId }: Props) {
    return (
        <div className="flex flex-col gap-4">
            {byColor(product).map(({ color, variants }) => (
                <section key={color} className="flex flex-col gap-2">
                    <h3 className="text-sm font-medium wrap-anywhere">
                        {color}
                    </h3>
                    <ul className="grid gap-2 lg:grid-cols-2 xl:grid-cols-3">
                        {variants.map((variant) => {
                            const none = locations.every(
                                ({ id }) => stockAt(variant, id) <= 0,
                            );

                            return (
                                <li key={variant.id}>
                                    <Link
                                        href={show(variant.code)}
                                        aria-current={
                                            variant.id === currentId
                                                ? 'page'
                                                : undefined
                                        }
                                        className={cn(
                                            'flex min-h-11 items-center gap-3 rounded-lg border px-3 py-2 text-sm outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                            variant.id === currentId &&
                                                'border-primary bg-accent',
                                        )}
                                    >
                                        <span className="min-w-10 text-base font-semibold wrap-anywhere tabular-nums">
                                            {variant.size}
                                        </span>
                                        <span
                                            className={cn(
                                                'flex-1 tabular-nums',
                                                none && 'text-muted-foreground',
                                            )}
                                        >
                                            {formatStock(variant, locations)}
                                            {!variant.active && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {t('Taglia disattivata')}
                                                </span>
                                            )}
                                        </span>
                                        {variant.price_cents !==
                                            product.price_cents && (
                                            <span className="font-medium whitespace-nowrap tabular-nums">
                                                <Price
                                                    price={variant}
                                                    stacked
                                                />
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            ))}
        </div>
    );
}
