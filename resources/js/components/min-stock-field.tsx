import { t } from '@/lib/i18n';
import { FormField } from '@/components/form-field';
import { Input } from '@/components/ui/input';

type Props = {
    value: string;
    onChange: (value: string) => void;
    /** Cosa vale lasciando vuoto; non c'è se sopra non c'è niente. */
    inherited?: number | null;
    /** Da dove arriva: "categoria". */
    from: string;
    error?: string;
};

/** La soglia di sotto scorta di una categoria o di un prodotto. */
export function MinStockField({
    value,
    onChange,
    inherited,
    from,
    error,
}: Props) {
    const empty =
        inherited === undefined
            ? t('Vuoto: nessun avviso.')
            : inherited
              ? t('Vuoto: vale :inherited, dalla :from. Zero: nessun avviso.', {
                    inherited,
                    from,
                })
              : t('Vuoto: vale la :from, che ora non ha una soglia.', { from });

    return (
        <FormField
            id="min_stock"
            label={t('Avvisa se una taglia in negozio scende sotto')}
            hint={empty}
            error={error}
        >
            <Input
                id="min_stock"
                inputMode="numeric"
                autoComplete="off"
                className="max-w-32"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </FormField>
    );
}
