import { t } from '@/lib/i18n';
import type { VariantLabel } from '@/types';

type Props = {
    variant: VariantLabel;
    /** Nelle tabelle con molte colonne la taglia sta qui, non in una sua. */
    withSize?: boolean;
};

/** Modello, marca e colore di una riga. */
export function VariantName({ variant, withSize = false }: Props) {
    return (
        <span className="block min-w-24">
            <span className="block font-medium wrap-break-word">
                {variant.name}
            </span>
            <span className="block text-xs font-normal wrap-break-word text-muted-foreground">
                {variant.brand} · {variant.color}
            </span>
            {withSize && (
                <span className="block text-sm">
                    {t('Taglia :size', { size: variant.size })}
                </span>
            )}
        </span>
    );
}
