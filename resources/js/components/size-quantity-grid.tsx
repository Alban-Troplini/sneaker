import { t } from '@/lib/i18n';
import { Input } from '@/components/ui/input';
import { byColor } from '@/lib/stock';
import { cn } from '@/lib/utils';

type SizedVariant = { id: number; color: string; size: string };

type Props<Variant> = {
    variants: Variant[];
    value: (variantId: number) => string;
    onChange: (variantId: number, qty: string) => void;
    /** Una riga sotto il campo, per esempio quanti pezzi risultano. */
    hint?: (variant: Variant) => string;
    /** Il primo campo si attiva appena compare. */
    autoFocus?: boolean;
};

/** Un campo per ogni taglia, divisi per colore. */
export function SizeQuantityGrid<Variant extends SizedVariant>({
    variants,
    value,
    onChange,
    hint,
    autoFocus = false,
}: Props<Variant>) {
    const first = byColor({ variants })[0]?.variants[0]?.id;

    return byColor({ variants }).map(({ color, variants: sizes }) => (
        <div
            key={color}
            role="group"
            aria-label={t('Pezzi :color', { color })}
            className="flex flex-col gap-2"
        >
            <p className="text-sm font-medium wrap-anywhere">{color}</p>
            <div className="flex flex-wrap gap-2">
                {sizes.map((variant) => (
                    <label
                        key={variant.id}
                        className={cn(
                            'flex flex-col gap-1 text-center text-xs text-muted-foreground',
                            hint ? 'w-16' : 'w-14',
                        )}
                    >
                        {variant.size}
                        <Input
                            inputMode="numeric"
                            autoComplete="off"
                            aria-label={t('Pezzi :color :size', {
                                color,
                                size: variant.size,
                            })}
                            className="px-1 text-center text-foreground tabular-nums"
                            autoFocus={autoFocus && variant.id === first}
                            value={value(variant.id)}
                            onChange={(event) =>
                                onChange(variant.id, event.target.value)
                            }
                        />
                        {hint && (
                            <span className="tabular-nums">
                                {hint(variant)}
                            </span>
                        )}
                    </label>
                ))}
            </div>
        </div>
    ));
}
