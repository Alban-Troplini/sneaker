import { t } from '@/lib/i18n';
import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

type Props = {
    product: { name: string; brand: string };
    onRemove: () => void;
    children: ReactNode;
};

/** Un articolo dentro un modulo, con il pulsante per toglierlo. */
export function ProductFieldset({ product, onRemove, children }: Props) {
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
                    aria-label={t('Togli :name', { name: product.name })}
                    onClick={onRemove}
                >
                    <X />
                </Button>
            </div>
            {children}
        </fieldset>
    );
}
